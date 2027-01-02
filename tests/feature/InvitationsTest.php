<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Migrations\CreateAccountActivationGrants;
use App\Database\Migrations\CreateAccountLifecycleAudit;
use App\Database\Migrations\CreateAccountPasswordResets;
use App\Database\Migrations\CreateAccountSessions;
use App\Database\Migrations\CreateAccountUsers;
use App\Database\Migrations\RetainActivationGenerations;
use App\Persistence\AccountPolicy;
use App\Persistence\AccountUserStore;
use App\Security\InvitationSecrets;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\AccountTransport;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\PermissionDeclaration;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Adapter\Auth\Security\JwtEncoder;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * Class InvitationsTest
 */
final class InvitationsTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const string PATH = '/api/v1/invitations';
    private const string ORIGIN = 'https://account.test';
    private const string BODY = '{"email":"invitee@example.test"}';
    /** @var BaseConnection<*, *> */
    private BaseConnection $connection;
    private UserId $actor;
    private string $adminToken;
    private string $memberToken;

    protected function setUp(): void
    {
        parent::setUp();
        Services::resetSingle('accountReads');
        Services::resetSingle('accountSessions');
        $this->connection = Database::connect();
        $forge = Database::forge($this->connection);
        $migrations = [
            '000000_CreateAccountSessions'         => CreateAccountSessions::class,
            '000001_CreateAccountUsers'            => CreateAccountUsers::class,
            '000002_CreateAccountActivationGrants' => CreateAccountActivationGrants::class,
            '000003_CreateAccountPasswordResets'   => CreateAccountPasswordResets::class,
            '000004_CreateAccountLifecycleAudit'   => CreateAccountLifecycleAudit::class,
            '000005_RetainActivationGenerations'   => RetainActivationGenerations::class
        ];
        foreach ($migrations as $file => $migration) {
            require_once APPPATH.'Database/Migrations/2026-12-07-'.$file.'.php';
            new $migration($forge)->up();
        }
        $settings = config(AccountTransport::class);
        $settings->origin = self::ORIGIN;
        $settings->csrfKey = bin2hex(random_bytes(32));
        $settings->accessKey = bin2hex(random_bytes(32));
        $settings->invitationKey = bin2hex(random_bytes(32));

        $now = new DateTimeImmutable();
        $policy = new AccountPolicy($this->connection);
        $member = Role::defineManaged(
            RoleId::fromString(AccountPolicy::MEMBER_ROLE_ID),
            RoleName::fromString(AccountPolicy::MEMBER_ROLE_NAME),
            [],
            $now
        );
        self::assertTrue($this->connection->transBegin());
        $policy->addMember($member);
        $this->actor = UserId::generate();
        $this->adminToken = $this->activate($this->actor, $now, [$member, $policy->administrator()]);
        $this->memberToken = $this->activate(UserId::generate(), $now, [$member]);
        self::assertTrue($this->connection->transCommit());
    }

    protected function tearDown(): void
    {
        service('superglobals')->unsetServer('REQUEST_URI');
        Services::resetSingle('accountReads');
        Services::resetSingle('accountSessions');
        Services::resetSingle('fightSynchronousCommandBus');
        $forge = Database::forge($this->connection);
        $tables = [
            'account_activation_grants', 'account_bootstrap', 'account_lifecycle_audit', 'account_password_resets',
            'account_session_digests', 'account_sessions', 'account_users', 'account_policy'
        ];
        foreach ($tables as $table) {
            $forge->dropTable($table, true);
        }
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string, string, int}>
     */
    public static function refused(): iterable
    {
        yield 'missing bearer' => [self::BODY, '', self::ORIGIN, 401];
        yield 'live member lacks permission' => [self::BODY, 'member', self::ORIGIN, 403];
        yield 'insecure origin' => [self::BODY, 'admin', 'http://account.test', 403];
        yield 'missing origin' => [self::BODY, 'admin', '', 403];
        yield 'invalid email' => ['{"email":"invalid"}', 'admin', self::ORIGIN, 400];
        yield 'malformed JSON' => ['{"email":', 'admin', self::ORIGIN, 400];
        yield 'duplicate email' => [
            '{"email":"invitee@example.test","email":"invitee@example.test"}', 'admin', self::ORIGIN, 400
        ];
        yield 'role supplied' => ['{"email":"invitee@example.test","role":"ROLE_USER"}', 'admin', self::ORIGIN, 400];
        yield 'target supplied' => ['{"email":"invitee@example.test","user_id":"target"}', 'admin', self::ORIGIN, 400];
        yield 'actor supplied' => ['{"email":"invitee@example.test","actor_id":"actor"}', 'admin', self::ORIGIN, 400];
    }

    #[DataProvider('refused')]
    public function test_refusal_does_not_dispatch(string $body, string $caller, string $origin, int $status): void
    {
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects(self::never())->method('execute');
        Services::injectMock('fightSynchronousCommandBus', $bus);

        $result = $this->postInvitation($body, match ($caller) {
            'member' => $this->memberToken,
            'admin' => $this->adminToken,
            default => ''
        }, $origin);
        $result->assertStatus($status);
        self::assertSame('no-store', $result->response()->getHeaderLine('Cache-Control'));
    }

    public function test_missing_invitation_key_refuses_before_dispatch_without_a_user_id(): void
    {
        config(AccountTransport::class)->invitationKey = '';
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects(self::never())->method('execute');
        Services::injectMock('fightSynchronousCommandBus', $bus);

        $result = $this->postInvitation(self::BODY, $this->adminToken);
        $result->assertStatus(503);
        self::assertSame('no-store', $result->response()->getHeaderLine('Cache-Control'));
        self::assertSame([
            'status'  => 'error',
            'message' => 'Service unavailable.'
        ], json_decode((string) $result->getJSON(), true));
    }

    public function test_uncertain_dispatch_uses_the_original_id_and_does_not_repeat_it(): void
    {
        $bus = $this->createMock(SynchronousCommandBus::class);
        $id = null;
        $bus->expects(self::once())->method('execute')->willReturnCallback(function (InvitePendingUser $command) use (
            &$id
        ): never {
            self::assertTrue($this->actor->equals($command->getActorId()));
            self::assertSame('invitee@example.test', $command->getEmail()->canonical());
            $id = $command->getUserId()->toString();

            throw new RuntimeException('private failure detail');
        });
        Services::injectMock('fightSynchronousCommandBus', $bus);

        $result = $this->postInvitation(self::BODY, $this->adminToken);
        $result->assertStatus(500);
        self::assertNotNull($id);
        self::assertSame([
            'status'  => 'error',
            'message' => 'The invitation may have been recorded. Do not retry without checking its status.',
            'data'    => ['user_id' => $id]
        ], json_decode((string) $result->getJSON(), true));
        self::assertSame('no-store', $result->response()->getHeaderLine('Cache-Control'));
    }

    public function test_native_operation_records_only_the_member_and_matches_its_published_contract(): void
    {
        $delegate = Services::fightSynchronousCommandBus();
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects(self::exactly(2))->method('execute')->willReturnCallback($delegate->execute(...));
        Services::injectMock('fightSynchronousCommandBus', $bus);

        $result = $this->postInvitation(self::BODY, $this->adminToken);
        $result->assertStatus(201);
        $body = json_decode((string) $result->getJSON(), true);
        self::assertIsString($body['data']['user_id'] ?? null);
        $id = UserId::fromString($body['data']['user_id']);
        self::assertSame(['status' => 'success', 'data' => ['user_id' => $id->toString()]], $body);
        self::assertSame('no-store', $result->response()->getHeaderLine('Cache-Control'));
        $user = Services::accountUserStore()->getById($id);
        self::assertNotNull($user);
        self::assertSame(UserState::PENDING_ACTIVATION, $user->getState());
        self::assertSame([AccountPolicy::MEMBER_ROLE_ID], array_map(
            static fn (RoleId $role): string => $role->toString(),
            $user->getRoleIds()
        ));
        $store = Services::accountActivationStore();
        $grant = $store->getLatestByUserId($id);
        self::assertNotNull($grant);
        self::assertFalse($grant->isBootstrap());
        self::assertSame(CredentialDeliveryStatus::PENDING, $grant->getDelivery()->getStatus());
        self::assertNotNull($grant->getDelivery()->getEncryptedMaterial());
        $now = new DateTimeImmutable();
        self::assertTrue($id->equals($store->findDue($now, 1)[0]->getUserId()));
        self::assertTrue($id->equals($store->findExpired($now->modify('+8 days'), 1)[0]->getUserId()));
        self::assertSame(1, $this->connection->table('account_lifecycle_audit')->countAllResults());

        $declaration = service('router')->getMatchedRouteOptions()[PermissionDeclaration::class] ?? null;
        self::assertInstanceOf(PermissionDeclaration::class, $declaration);
        self::assertSame('INVITE_USERS', $declaration->getRequirements()[0]->toString());
        $source = file_get_contents(ROOTPATH.'docs/engineering/invitations.openapi.json');
        self::assertIsString($source);
        $operation = json_decode($source, true, flags: JSON_THROW_ON_ERROR)['paths'][self::PATH]['post'];
        self::assertSame([['bearer' => []]], $operation['security']);
        $schema = $operation['requestBody']['content']['application/json']['schema'];
        self::assertSame(['email'], $schema['required']);
        self::assertFalse($schema['additionalProperties']);
        self::assertArrayHasKey(201, $operation['responses']);
        self::assertArrayHasKey(409, $operation['responses']);
        self::assertArrayHasKey(500, $operation['responses']);

        $this->postInvitation('{"email":"Invitee@EXAMPLE.TEST"}', $this->adminToken)->assertStatus(409);
        self::assertSame(1, $this->connection->table('account_lifecycle_audit')->countAllResults());
    }

    public function test_ordinary_user_can_activate_with_the_existing_native_operation(): void
    {
        $id = UserId::generate();
        $settings = config(AccountTransport::class);
        Services::fightSynchronousCommandBus()->execute(new InvitePendingUser(
            $this->actor,
            $id,
            EmailAddress::fromString('activate-me@example.test')
        ));
        $grants = Services::accountActivationStore();
        $material = $grants->getLatestByUserId($id)?->getDelivery()->getEncryptedMaterial();
        self::assertNotNull($material);
        $credential = new InvitationSecrets($settings->activationEncryptionKey())->decrypt($material);
        $nonce = bin2hex(random_bytes(32));
        $expires = time() + 60;
        $proof = hash_hmac('sha256', "account-csrf-v1\n".self::ORIGIN."\n$nonce\n$expires", $settings->csrfKey);
        $path = '/api/v1/auth/activate';
        Services::resetSingle('response');
        service('superglobals')->setServer('REQUEST_URI', $path);
        $result = $this->withHeaders([
            'Host'         => 'account.test',
            'Origin'       => self::ORIGIN,
            'Content-Type' => 'application/json',
            'X-CSRF-Proof' => "$expires.$proof",
            'Cookie'       => '__Secure-codeigniter_account_csrf='.$nonce
        ])->withBody(json_encode([
            'user_id'               => $id->toString(),
            'credential'            => $credential,
            'password'              => 'synthetic password',
            'password_confirmation' => 'synthetic password'
        ], JSON_THROW_ON_ERROR))->post($path);

        $result->assertStatus(200);
        $user = Services::accountUserStore()->getById($id);
        self::assertNotNull($user);
        self::assertSame(UserState::ACTIVE, $user->getState());
        self::assertTrue($user->hasRole(RoleId::fromString(AccountPolicy::MEMBER_ROLE_ID)));
        self::assertTrue($grants->getLatestByUserId($id)?->isConsumed());
    }

    /**
     * Seeds a User with current sign-in authority and returns its synthetic access token
     *
     * @param UserId            $id
     * @param DateTimeImmutable $at
     * @param Role[]            $roles
     *
     * @phpstan-param list<Role> $roles
     */
    private function activate(UserId $id, DateTimeImmutable $at, array $roles): string
    {
        $user = User::invite($id, EmailAddress::fromString($id->toString().'@example.test'), $at);
        foreach ($roles as $role) {
            $user->assignRole($role->getId(), $at);
        }
        $store = new AccountUserStore($this->connection);
        self::assertTrue($store->addWithRoleAssignments($user, $roles));
        $active = clone $user;
        $active->activate(PasswordHash::fromString(password_hash('synthetic fixture', PASSWORD_BCRYPT)), $at);
        $session = RefreshSession::start(
            RefreshSessionId::generate(),
            $id,
            RefreshCredential::fromString(bin2hex(random_bytes(32))),
            $at,
            $at->modify('+1 hour'),
            $at->modify('+2 hours'),
            $active->getAuthenticationVersion(),
            false
        );
        self::assertTrue($store->replaceAuthenticationAuthorityAndAddRefreshSession($user, $active, $session));

        return new JwtEncoder(config(AccountTransport::class)->accessSigningKey())->encode([
            'auth_version' => $active->getAuthenticationVersion(),
            'iat'          => $at->getTimestamp(),
            'sid'          => $session->getId()->toString(),
            'sub'          => $id->toString(),
            'type'         => 'access'
        ], $at->modify('+15 minutes'));
    }

    /**
     * Exercises the registered route and filters for one synthetic request
     */
    private function postInvitation(string $body, string $token, string $origin = self::ORIGIN): TestResponse
    {
        Services::resetSingle('response');
        service('superglobals')->setServer('REQUEST_URI', self::PATH);
        $headers = ['Host' => 'account.test', 'Content-Type' => 'application/json'];
        if ($origin !== '') {
            $headers['Origin'] = $origin;
        }
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->withHeaders($headers)->withBody($body)->post(self::PATH);
    }
}
