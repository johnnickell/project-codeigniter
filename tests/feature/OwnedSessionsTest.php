<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Migrations\CreateAccountPasswordResets;
use App\Database\Migrations\CreateAccountSessions;
use App\Database\Migrations\CreateAccountUsers;
use App\Persistence\AccountPermissions;
use App\Persistence\AccountPolicy;
use App\Persistence\AccountRoles;
use App\Persistence\AccountSessionStore;
use App\Persistence\AccountUserStore;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\AccountTransport;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\PermissionDeclaration;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Auth\Security\JwtEncoder;
use Fight\Common\Domain\Value\Internet\EmailAddress;

/**
 * Class OwnedSessionsTest
 */
final class OwnedSessionsTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const string PATH = '/api/v1/me/sessions';
    /** @var BaseConnection<*, *> */
    private BaseConnection $connection;
    private AccountSessionStore $store;
    private DateTimeImmutable $now;
    private RefreshSession $current;
    private RefreshSession $other;
    private RefreshSession $foreign;
    private RefreshCredential $otherCredential;
    private RefreshCredential $currentCredential;

    protected function setUp(): void
    {
        parent::setUp();
        Services::resetSingle('accountReads');
        Services::resetSingle('accountSessions');
        $this->connection = Database::connect();
        $this->store = new AccountSessionStore($this->connection);
        $this->now = new DateTimeImmutable();
        require_once APPPATH.'Database/Migrations/2026-12-07-000000_CreateAccountSessions.php';
        require_once APPPATH.'Database/Migrations/2026-12-07-000001_CreateAccountUsers.php';
        require_once APPPATH.'Database/Migrations/2026-12-07-000003_CreateAccountPasswordResets.php';
        $forge = Database::forge($this->connection);
        (new CreateAccountSessions($forge))->up();
        (new CreateAccountUsers($forge))->up();
        (new CreateAccountPasswordResets($forge))->up();
        $settings = config(AccountTransport::class);
        $settings->origin = 'https://account.test';
        $settings->accessKey = bin2hex(random_bytes(32));
        $settings->csrfKey = bin2hex(random_bytes(32));
        $this->currentCredential = RefreshCredential::fromString(bin2hex(random_bytes(32)));
        $this->otherCredential = RefreshCredential::fromString(bin2hex(random_bytes(32)));

        $users = new AccountUserStore($this->connection);
        $owner = $this->pending('owner@example.test');
        $policy = new AccountPolicy($this->connection);
        $role = $policy->administrator();
        $member = Role::defineManaged(
            RoleId::fromString(AccountPolicy::MEMBER_ROLE_ID),
            RoleName::fromString(AccountPolicy::MEMBER_ROLE_NAME),
            [],
            $this->now
        );
        $owner->assignRole($role->getId(), $this->now);
        $owner->assignRole($member->getId(), $this->now);
        $foreign = $this->pending('other@example.test');
        self::assertTrue($this->connection->transBegin());
        $policy->addMember($member);
        self::assertTrue($users->addWithRoleAssignments($owner, [$role, $member]));
        $users->add($foreign);
        $this->current = $this->activate($users, $owner, $this->currentCredential);
        $this->foreign = $this->activate($users, $foreign, RefreshCredential::fromString(bin2hex(random_bytes(32))));
        $this->other = $this->session($owner->getId(), $this->otherCredential, $this->now->modify('-1 minute'), 1);
        $this->store->add($this->other);
        $this->store->add($this->session(
            $owner->getId(),
            RefreshCredential::fromString(bin2hex(random_bytes(32))),
            $this->now->modify('-3 hours'),
            1
        ));
        self::assertTrue($this->connection->transCommit());
    }

    protected function tearDown(): void
    {
        service('superglobals')->unsetServer('REQUEST_URI');
        Services::resetSingle('accountRoles');
        Services::resetSingle('accountReads');
        Services::resetSingle('accountSessions');
        if ($this->connection->transDepth > 0) {
            $this->connection->transRollback();
        }
        $forge = Database::forge($this->connection);
        $forge->dropTable('account_password_resets');
        (new CreateAccountUsers($forge))->down();
        (new CreateAccountSessions($forge))->down();
        parent::tearDown();
    }

    public function test_list_pages_only_live_own_rows_in_creation_order(): void
    {
        $first = $this->request('GET', self::PATH.'?page=1&per_page=1', $this->current);
        $first->assertStatus(200);
        self::assertSame('no-store', $first->response()->getHeaderLine('Cache-Control'));
        self::assertSame('application/json', $first->response()->getHeaderLine('Content-Type'));
        $data = $first->getJSON();
        self::assertSame([
            'status' => 'success',
            'data'   => [
                'page'          => 1,
                'per_page'      => 1,
                'total_pages'   => 2,
                'total_records' => 2,
                'records'       => [[
                    'session_id'          => $this->other->getId()->toString(),
                    'browser_family'      => 'Unknown',
                    'device_class'        => 'unknown',
                    'created_at'          => $this->now->modify('-1 minute')->format(DATE_ATOM),
                    'last_activity_at'    => $this->now->modify('-1 minute')->format(DATE_ATOM),
                    'idle_expires_at'     => $this->now->modify('+59 minutes')->format(DATE_ATOM),
                    'absolute_expires_at' => $this->now->modify('+119 minutes')->format(DATE_ATOM),
                    'remembered'          => false,
                    'current'             => false
                ]]
            ]
        ], json_decode((string) $data, true));
        $second = $this->request('GET', self::PATH.'?page=2&per_page=1', $this->current);
        $second->assertJSONFragment(['data' => ['records' => [[
            'session_id' => $this->current->getId()->toString(), 'current' => true
        ]]]]);
        $empty = $this->request('GET', self::PATH.'?page=3&per_page=1', $this->current);
        $empty->assertJSONFragment(['data' => ['records' => [], 'total_records' => 2]]);
        $this->request('GET', self::PATH.'?page=1001', $this->current)->assertStatus(400);
    }

    public function test_native_routes_reject_a_live_account_without_own_session_permissions(): void
    {
        $this->request('GET', self::PATH, $this->foreign)->assertStatus(403);
        $this->assertRequiredPermission('READ_OWN_SESSIONS');
        $this->request('DELETE', self::PATH.'/'.$this->foreign->getId()->toString(), $this->foreign)->assertStatus(403);
        $this->assertRequiredPermission('DELETE_OWN_SESSIONS');
        self::assertFalse($this->store->getById($this->foreign->getId())?->isRevoked());
    }

    public function test_read_only_account_can_list_but_cannot_write_a_revocation(): void
    {
        $this->grantOnly(AccountPermissions::READ_OWN_SESSIONS);
        $this->request('GET', self::PATH, $this->current)->assertStatus(200);
        $this->request('DELETE', self::PATH.'/'.$this->other->getId()->toString(), $this->current)->assertStatus(403);

        $persisted = $this->store->getById($this->other->getId());
        self::assertInstanceOf(RefreshSession::class, $persisted);
        self::assertSame(0, $persisted->getRevision());
        self::assertFalse($persisted->isRevoked());
    }

    public function test_revoke_only_account_can_revoke_without_list_permission(): void
    {
        $this->grantOnly(AccountPermissions::DELETE_OWN_SESSIONS);
        $this->request('GET', self::PATH, $this->current)->assertStatus(403);
        $this->request('DELETE', self::PATH.'/'.$this->other->getId()->toString(), $this->current)->assertStatus(200);

        $persisted = $this->store->getById($this->other->getId());
        self::assertInstanceOf(RefreshSession::class, $persisted);
        self::assertSame(1, $persisted->getRevision());
        self::assertTrue($persisted->isRevoked());
    }

    public function test_only_non_current_owned_session_can_be_revoked_and_no_longer_has_access(): void
    {
        $currentPath = self::PATH.'/'.$this->current->getId()->toString();
        $conflict = $this->request('DELETE', $currentPath, $this->current);
        $conflict->assertStatus(409);
        $conflict->assertJSONExact([
            'status' => 'fail',
            'data'   => ['message' => 'Use Logout for the current session.', 'intent' => 'use_logout']
        ]);
        self::assertSame(0, $this->store->getById($this->current->getId())?->getRevision());

        $foreignPath = self::PATH.'/'.$this->foreign->getId()->toString();
        $this->request('DELETE', $foreignPath, $this->current)->assertStatus(404);
        self::assertSame(0, $this->store->getById($this->foreign->getId())?->getRevision());

        $targetPath = self::PATH.'/'.$this->other->getId()->toString();
        $result = $this->request('DELETE', $targetPath, $this->current);
        $result->assertStatus(200);
        $result->assertJSONExact(['status' => 'success', 'data' => null]);
        self::assertTrue($this->store->getById($this->other->getId())?->isRevoked());
        $this->request('DELETE', $targetPath, $this->current)->assertStatus(404);
        self::assertSame(1, $this->store->getById($this->other->getId())->getRevision());
        $this->request('GET', self::PATH, $this->current)->assertJSONFragment(['data' => ['total_records' => 1]]);
        $this->request('GET', '/api/v1/me', $this->other)->assertStatus(401);
        $this->cookieMutation('refresh', $this->otherCredential)->assertStatus(401);
        $this->cookieMutation('logout', $this->currentCredential)->assertStatus(200);
        $this->request('GET', '/api/v1/me', $this->current)->assertStatus(401);
    }

    /**
     * Narrows the synthetic owner's role snapshot without replacing authentication or admission
     */
    private function grantOnly(string $permission): void
    {
        $policy = new AccountPolicy($this->connection);
        $role = $policy->administrator();
        $id = (new AccountPermissions($policy))->getByName(PermissionName::fromString($permission))?->getId();
        self::assertInstanceOf(PermissionId::class, $id);
        $narrow = Role::reconstitute(
            $role->getId(),
            $role->getName(),
            [$id],
            true,
            $role->getCreatedAt(),
            $role->getUpdatedAt(),
            $role->getRevision()
        );
        $roles = $this->createMock(RoleRepository::class);
        $catalog = new AccountRoles(new AccountPolicy($this->connection));
        $roles->expects(self::atLeastOnce())->method('getByIds')->willReturnCallback(
            static fn (array $ids): array => array_map(
                static fn (Role $stored): Role => $stored->getId()->equals($narrow->getId()) ? $narrow : $stored,
                $catalog->getByIds(array_values($ids))
            )
        );
        $roles->method('getByName')->willReturn($narrow);
        Services::injectMock('accountRoles', $roles);
    }

    /**
     * Checks the permission resolved from the actual matched native route
     */
    private function assertRequiredPermission(string $name): void
    {
        $declaration = service('router')->getMatchedRouteOptions()[PermissionDeclaration::class] ?? null;
        self::assertInstanceOf(PermissionDeclaration::class, $declaration);
        self::assertSame([$name], array_map(
            static fn(PermissionName $permission): string => $permission->toString(),
            $declaration->getRequirements()
        ));
    }

    /**
     * Creates a pending synthetic account
     */
    private function pending(string $email): User
    {
        return User::invite(UserId::generate(), EmailAddress::fromString($email), $this->now);
    }

    /**
     * Activates a synthetic account with a saved session
     */
    private function activate(AccountUserStore $users, User $pending, RefreshCredential $credential): RefreshSession
    {
        $active = clone $pending;
        $active->activate(PasswordHash::fromString(password_hash('synthetic fixture', PASSWORD_BCRYPT)), $this->now);
        $session = $this->session($active->getId(), $credential, $this->now, $active->getAuthenticationVersion());
        self::assertTrue($users->replaceAuthenticationAuthorityAndAddRefreshSession($pending, $active, $session));

        return $session;
    }

    /**
     * Creates a session with bounded fixture deadlines
     */
    private function session(
        UserId $owner,
        RefreshCredential $credential,
        DateTimeImmutable $at,
        int $version
    ): RefreshSession {
        return RefreshSession::start(
            RefreshSessionId::generate(),
            $owner,
            $credential,
            $at,
            $at->modify('+1 hour'),
            $at->modify('+2 hours'),
            $version,
            false
        );
    }

    /**
     * Sends a synthetic request through native routing and Bearer admission
     */
    private function request(string $method, string $path, RefreshSession $session): TestResponse
    {
        $token = (new JwtEncoder(config(AccountTransport::class)->accessSigningKey()))->encode([
            'auth_version' => $session->getAuthenticationVersion(),
            'iat'          => $this->now->getTimestamp(),
            'sid'          => $session->getId()->toString(),
            'sub'          => $session->getUserId()->toString(),
            'type'         => 'access'
        ], $this->now->modify('+15 minutes'));
        $headers = [
            'Host'          => 'account.test',
            'Origin'        => 'https://account.test',
            'Authorization' => 'Bearer '.$token
        ];
        Services::resetSingle('response');
        service('superglobals')->setServer('REQUEST_URI', $path);
        if ($method === 'DELETE') {
            $headers['Content-Type'] = 'application/json';
        }

        return $this->withHeaders($headers)->withBody($method === 'DELETE' ? '{}' : '')->call($method, $path);
    }

    /**
     * Checks the native cookie-backed operation with a synthetic proof
     */
    private function cookieMutation(string $operation, RefreshCredential $credential): TestResponse
    {
        $nonce = bin2hex(random_bytes(32));
        $expires = time() + 60;
        $proof = hash_hmac(
            'sha256',
            "account-csrf-v1\nhttps://account.test\n$nonce\n$expires",
            config(AccountTransport::class)->csrfKey
        );
        $path = '/api/v1/auth/'.$operation;
        $nonceCookie = '__Secure-codeigniter_account_csrf='.$nonce;
        $refreshCookie = '__Secure-codeigniter_account_refresh='.$credential->toString();
        Services::resetSingle('response');
        service('superglobals')->setServer('REQUEST_URI', $path);

        return $this->withHeaders([
            'Host'         => 'account.test',
            'Origin'       => 'https://account.test',
            'Content-Type' => 'application/json',
            'X-CSRF-Proof' => "$expires.$proof",
            'Cookie'       => "$nonceCookie; $refreshCookie"
        ])->withBody('{}')->post($path);
    }
}
