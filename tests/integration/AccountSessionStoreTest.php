<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Database\Migrations\CreateAccountSessions;
use App\Persistence\AccountSessionStore;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use PHPUnit\Framework\TestCase;

/**
 * Class AccountSessionStoreTest
 */
final class AccountSessionStoreTest extends TestCase
{
    /** @var BaseConnection<*, *> */
    private BaseConnection $db;
    private AccountSessionStore $store;

    protected function setUp(): void
    {
        $this->db = Database::connect(['DBDriver' => 'SQLite3', 'database' => ':memory:'], false);
        $this->store = new AccountSessionStore($this->db);
        require_once APPPATH.'Database/Migrations/2026-12-07-000000_CreateAccountSessions.php';
        (new CreateAccountSessions(Database::forge($this->db)))->up();
    }

    protected function tearDown(): void
    {
        $this->db->close();
    }

    public function test_rotating_a_persisted_session_moves_the_digest_and_rejects_a_stale_revision(): void
    {
        $first = RefreshCredential::fromString(bin2hex(random_bytes(32)));
        $second = RefreshCredential::fromString(bin2hex(random_bytes(32)));
        $at = new DateTimeImmutable('2026-12-07T10:00:00.123456+00:00');
        $session = RefreshSession::start(
            RefreshSessionId::generate(),
            UserId::generate(),
            $first,
            $at,
            $at->modify('+1 hour'),
            $at->modify('+2 hours'),
            1,
            false
        );
        self::assertTrue($this->db->transBegin());
        $this->store->add($session);
        self::assertTrue($this->db->transCommit());

        $rotatedAt = $at->modify('+2 seconds');
        $rotated = $session->rotate($second, $rotatedAt, $at->modify('+1 hour'));
        self::assertTrue($this->db->transBegin());
        self::assertTrue($this->store->replace($session, $rotated));
        self::assertFalse($this->store->replace($session, $session->revoke()));
        self::assertTrue($this->db->transCommit());

        self::assertNull($this->store->getByCredential($first));
        $current = $this->store->getByCredential($second);
        self::assertNotNull($current);
        self::assertSame(1, $current->getRevision());
        self::assertEquals($rotatedAt, $current->getLastActivityAt());
        $prior = $this->store->getByUsedCredential($first);
        self::assertNotNull($prior);
        self::assertTrue($prior->getId()->equals($current->getId()));
        self::assertTrue($prior->matchesUsedCredential($first));
    }
}
