<?php

declare(strict_types=1);

namespace App\Persistence;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;
use RuntimeException;

/**
 * Class AccountSessionStore
 */
final readonly class AccountSessionStore implements RefreshSessionRepository
{
    /**
     * Constructs AccountSessionStore
     *
     * @param BaseConnection $db
     *
     * @phpstan-param BaseConnection<*, *> $db
     */
    public function __construct(private BaseConnection $db)
    {
    }

    /**
     * Inserts a new session within the caller's User authority transaction
     */
    public function add(RefreshSession $session): void
    {
        $this->requireTransaction();
        if ($session->getRevision() !== 0 || $session->isRevoked()) {
            throw new LogicException('Only a newly started account session may be inserted.');
        }
        $row = self::state($session) + [
            'id'                  => $session->getId()->toString(),
            'user_id'             => $session->getUserId()->toString(),
            'created_at'          => StoredRefreshSession::instant($session->getCreatedAt()),
            'absolute_expires_at' => StoredRefreshSession::instant($session->getAbsoluteExpiresAt()),
            'remembered'          => (int) $session->isRemembered(),
            'credential_position' => 0
        ];
        if (!$this->db->table('account_sessions')->insert($row)) {
            throw new RuntimeException('Could not insert account session.');
        }
        $this->appendDigest($session, 0);
    }

    /**
     * @inheritDoc
     */
    public function getById(RefreshSessionId $id): ?RefreshSession
    {
        return $this->sessions($this->query()->where('s.id', $id->toString()))[0] ?? null;
    }

    /**
     * @inheritDoc
     */
    public function getByUserId(UserId $userId, DateTimeImmutable $at, Pagination $pagination): ResultSet
    {
        // shortcut: this first-account slice has no session-list endpoint; move paging into SQL before exposing it.
        $sessions = $this->getAllActiveByUserId($userId, $at);
        $page = array_slice($sessions, $pagination->offset(), $pagination->limit());

        return ResultSet::strict(
            $pagination->page(),
            $pagination->perPage(),
            count($sessions),
            ArrayList::of(RefreshSession::class)->replace($page)
        );
    }

    /**
     * @inheritDoc
     */
    public function getAllActiveByUserId(UserId $userId, DateTimeImmutable $at): array
    {
        $instant = StoredRefreshSession::instant($at);

        return $this->sessions($this->query()->where([
            's.user_id'               => $userId->toString(),
            's.revoked'               => 0,
            's.idle_expires_at >'     => $instant,
            's.absolute_expires_at >' => $instant
        ]));
    }

    /**
     * @inheritDoc
     */
    public function getByCredential(RefreshCredential $refreshCredential): ?RefreshSession
    {
        return $this->byDigest($refreshCredential, false);
    }

    /**
     * @inheritDoc
     */
    public function getByUsedCredential(RefreshCredential $refreshCredential): ?RefreshSession
    {
        return $this->byDigest($refreshCredential, true);
    }

    /**
     * @inheritDoc
     */
    public function replace(RefreshSession $expected, RefreshSession $replacement): bool
    {
        $this->requireTransaction();
        if (
            !$replacement->getId()->equals($expected->getId())
            || $replacement->getRevision() !== $expected->getRevision() + 1
            || !$replacement->getUserId()->equals($expected->getUserId())
            || $replacement->getAuthenticationVersion() !== $expected->getAuthenticationVersion()
            || $replacement->getCreatedAt() != $expected->getCreatedAt()
            || $replacement->getAbsoluteExpiresAt() != $expected->getAbsoluteExpiresAt()
            || $replacement->isRemembered() !== $expected->isRemembered() || $expected->isRevoked()
        ) {
            return false;
        }

        $id = $expected->getId()->toString();
        $rotated = !hash_equals($expected->getCredentialDigest(), $replacement->getCredentialDigest());
        $position = $this->digestPosition($expected);
        if ($position === null) {
            return false;
        }
        $newPosition = $position + (int) $rotated;
        $updated = $this->db->table('account_sessions')->where([
            'id'                  => $id,
            'revision'            => $expected->getRevision(),
            'credential_position' => $position
        ])->update(self::state($replacement) + ['credential_position' => $newPosition]);
        if (!$updated) {
            throw new RuntimeException('Could not update account session.');
        }
        if ($this->db->affectedRows() !== 1) {
            return false;
        }
        if ($rotated) {
            $this->appendDigest($replacement, $newPosition);
        }

        return true;
    }

    /**
     * Projects only mutable persistence fields for rotation or revocation
     *
     * @return array<string, int|string>
     */
    private static function state(RefreshSession $session): array
    {
        return [
            'last_activity_at'       => StoredRefreshSession::instant($session->getLastActivityAt()),
            'idle_expires_at'        => StoredRefreshSession::instant($session->getIdleExpiresAt()),
            'authentication_version' => $session->getAuthenticationVersion(),
            'revision'               => $session->getRevision(),
            'revoked'                => (int) $session->isRevoked()
        ];
    }

    /**
     * Resolves the candidate predecessor digest position
     */
    private function digestPosition(RefreshSession $expected): ?int
    {
        $query = $this->db->table('account_session_digests')->select('position')->where([
            'digest'     => $expected->getCredentialDigest(),
            'session_id' => $expected->getId()->toString()
        ])->get();
        if (!$query instanceof BaseResult) {
            throw new RuntimeException('Could not read account session digest index.');
        }
        $row = $query->getRowArray();

        return $row === null ? null : StoredRefreshSession::integer($row['position']);
    }

    /**
     * Registers one digest without persisting any raw credential
     */
    private function appendDigest(RefreshSession $session, int $position): void
    {
        $row = [
            'digest'     => $session->getCredentialDigest(),
            'session_id' => $session->getId()->toString(),
            'position'   => $position
        ];
        if (!$this->db->table('account_session_digests')->insert($row)) {
            throw new RuntimeException('Could not insert account session digest.');
        }
    }

    /**
     * Finds a session by a current or historical digest
     */
    private function byDigest(RefreshCredential $credential, bool $used): ?RefreshSession
    {
        $query = $this->query()->join('account_session_digests k', 'k.session_id = s.id')
            ->where('k.digest', $credential->digest())
            ->where($used ? 'k.position < s.credential_position' : 'k.position = s.credential_position', null, false);

        return $this->sessions($query)[0] ?? null;
    }

    /**
     * Reads the session and its complete ordered digest index in one snapshot
     *
     * @return BaseBuilder<*>
     */
    private function query(): BaseBuilder
    {
        return $this->db->table('account_sessions s')->select('s.*, d.digest, d.position AS digest_position')
            ->join('account_session_digests d', 'd.session_id = s.id', 'left')
            ->orderBy('s.id', 'ASC')->orderBy('d.position', 'ASC');
    }

    /**
     * Restores each complete session once
     *
     * @param BaseBuilder $builder
     *
     * @phpstan-param BaseBuilder<*> $builder
     *
     * @return list<RefreshSession>
     */
    private function sessions(BaseBuilder $builder): array
    {
        $query = $builder->get();
        if (!$query instanceof BaseResult) {
            throw new RuntimeException('Could not read account sessions.');
        }
        $sessions = [];
        $records = [];
        foreach ($query->getResultArray() as $row) {
            $id = StoredRefreshSession::text($row['id']);
            $records[$id] ??= ['row' => $row, 'digests' => []];
            if (StoredRefreshSession::integer($row['digest_position']) !== count($records[$id]['digests'])) {
                throw new RuntimeException('Noncontiguous account session digest history.');
            }
            $records[$id]['digests'][] = StoredRefreshSession::text($row['digest']);
        }
        foreach ($records as $record) {
            $sessions[] = StoredRefreshSession::restore($record['row'], $record['digests']);
        }

        return $sessions;
    }

    /**
     * Requires the actual caller-owned transaction rather than opening a nested one
     */
    private function requireTransaction(): void
    {
        if ($this->db->transDepth !== 1) {
            throw new LogicException('An account session write requires a single owning transaction.');
        }
    }
}
