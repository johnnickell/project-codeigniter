<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Database\Migrations\CreateAccountActivationGrants;
use App\Database\Migrations\CreateAccountPasswordResets;
use App\Database\Migrations\CreateAccountSessions;
use App\Database\Migrations\CreateAccountUsers;
use App\Database\Migrations\RetainActivationGenerations;
use App\Persistence\AccountActivationStore;
use App\Persistence\AccountBootstrapEvidence;
use App\Persistence\AccountPasswordResetStore;
use App\Persistence\AccountPermissions;
use App\Persistence\AccountPolicy;
use App\Persistence\AccountRoles;
use App\Persistence\AccountSessionStore;
use App\Persistence\AccountUserLifecycleFence;
use App\Persistence\AccountUserStore;
use App\Security\InvitationSecrets;
use App\Security\PasswordResetSecrets;
use App\Services\AccountClock;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Query;
use CodeIgniter\Events\Events;
use Config\AccountTransport;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthoritativePrincipalResolver;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\RequestPasswordResetHandler;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionRevocationService;
use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEligibility;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEvidence;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\RequestPasswordReset;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetCredential;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrant;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\Exception\DuplicateEmailException;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Adapter\Auth\Security\PhpPasswordHasher;
use Fight\Common\Adapter\Auth\Security\PhpPasswordValidator;
use Fight\Common\Adapter\Persistence\CodeIgniter\CodeIgniterTransactionalUnitOfWork;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\PreconditionFailed;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\TestCase;

/**
 * Class AccountUserStoreTest
 */
final class AccountUserStoreTest extends TestCase
{
    /** @var BaseConnection<mixed, mixed> */
    private BaseConnection $db;
    private AccountSessionStore $sessions;
    private AccountUserStore $users;

    protected function setUp(): void
    {
        $this->db = Database::connect(['DBDriver' => 'SQLite3', 'database' => ':memory:'], false);
        require_once APPPATH.'Database/Migrations/2026-12-07-000000_CreateAccountSessions.php';
        require_once APPPATH.'Database/Migrations/2026-12-07-000001_CreateAccountUsers.php';
        require_once APPPATH.'Database/Migrations/2026-12-07-000002_CreateAccountActivationGrants.php';
        $forge = Database::forge($this->db);
        (new CreateAccountSessions($forge))->up();
        (new CreateAccountUsers($forge))->up();
        (new CreateAccountActivationGrants($forge))->up();
        require_once APPPATH.'Database/Migrations/2026-12-07-000005_RetainActivationGenerations.php';
        (new RetainActivationGenerations($forge))->up();
        require_once APPPATH.'Database/Migrations/2026-12-07-000003_CreateAccountPasswordResets.php';
        (new CreateAccountPasswordResets($forge))->up();
        $this->sessions = new AccountSessionStore($this->db);
        $this->users = new AccountUserStore($this->db);
    }

    protected function tearDown(): void
    {
        $this->db->close();
    }

    public function test_authority_and_session_commit_together_and_refuse_stale_replacement(): void
    {
        $at = new DateTimeImmutable('2026-12-07T10:00:00.123456+00:00');
        $user = User::invite(UserId::generate(), EmailAddress::fromString('First@example.test'), $at);
        self::assertTrue($this->db->transBegin());
        $this->users->add($user);
        self::assertTrue($this->db->transCommit());

        $pending = $this->users->getByEmail(EmailAddress::fromString('first@example.test'));
        self::assertNotNull($pending);
        $active = clone $pending;
        $active->activate(PasswordHash::fromString(password_hash('synthetic password only', PASSWORD_BCRYPT)), $at);
        $session = $this->session($active, $at);

        self::assertTrue($this->db->transBegin());
        self::assertTrue($this->users->replaceAuthenticationAuthorityAndAddRefreshSession($pending, $active, $session));
        self::assertTrue($this->db->transRollback());
        self::assertSame(UserState::PENDING_ACTIVATION, $this->users->getById($user->getId())?->getState());
        self::assertNull($this->sessions->getById($session->getId()));

        self::assertTrue($this->db->transBegin());
        self::assertTrue($this->users->replaceAuthenticationAuthorityAndAddRefreshSession($pending, $active, $session));
        $loser = $this->session($active, $at);
        self::assertFalse($this->users->replaceAuthenticationAuthorityAndAddRefreshSession($pending, $active, $loser));
        self::assertTrue($this->db->transCommit());
        self::assertSame(UserState::ACTIVE, $this->users->getById($user->getId())?->getState());
        self::assertNotNull($this->sessions->getById($session->getId()));
        self::assertNull($this->sessions->getById($loser->getId()));
    }

    public function test_a_second_identity_cannot_claim_the_same_canonical_email(): void
    {
        $at = new DateTimeImmutable('2026-12-07T10:00:00+00:00');
        self::assertTrue($this->db->transBegin());
        $this->users->add(User::invite(UserId::generate(), EmailAddress::fromString('First@example.test'), $at));
        self::assertTrue($this->db->transCommit());
        self::assertTrue($this->db->transBegin());

        $this->expectException(DuplicateEmailException::class);
        try {
            $this->users->add(User::invite(UserId::generate(), EmailAddress::fromString('first@example.test'), $at));
        } finally {
            $this->db->transRollback();
        }
    }

    public function test_only_the_current_managed_role_can_reserve_the_first_admin(): void
    {
        $at = new DateTimeImmutable('2026-12-07T10:00:00+00:00');
        $policy = new AccountPolicy($this->db);
        $role = $policy->administrator();
        $member = $this->member($at);
        $user = User::invite(UserId::generate(), EmailAddress::fromString('first@example.test'), $at);
        $user->assignRole($role->getId(), $at);
        $second = User::invite(UserId::generate(), EmailAddress::fromString('second@example.test'), $at);
        $second->assignRole($role->getId(), $at);
        $second->assignRole($member->getId(), $at);

        self::assertTrue($this->db->transBegin());
        $policy->addMember($member);
        self::assertFalse($this->users->addWithRoleAssignments($user, [$role]));
        $user->assignRole($member->getId(), $at);
        self::assertFalse($this->users->addWithRoleAssignments($user, [$member, $role->reconcileManaged(
            $role->getName(),
            [],
            $at
        )]));
        self::assertTrue($this->users->addWithRoleAssignments($user, [$role, $member]));
        self::assertFalse($this->users->addWithRoleAssignments($second, [$role, $member]));
        self::assertTrue($this->db->transCommit());
        self::assertTrue($this->users->getById($user->getId())?->hasRole($role->getId()));
        self::assertNull($this->users->getById($second->getId()));
    }

    public function test_any_user_closes_bootstrap_under_the_installation_guard(): void
    {
        // SQLite runs the real occupancy read; the PostgreSQL-only table lock is doubled.
        $guard = $this->getMockBuilder(BaseConnection::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['__get', 'getPlatform', 'query', 'table'])
            ->getMockForAbstractClass();
        $guard->method('__get')->with('transDepth')->willReturnCallback(fn (): int => $this->db->transDepth);
        $guard->method('getPlatform')->willReturn('Postgre');
        $guard->expects(self::exactly(2))->method('query')->with(
            self::matchesRegularExpression('/^LOCK TABLE .*"account_users".* IN SHARE ROW EXCLUSIVE MODE$/')
        )->willReturn(true);
        $guard->method('table')->willReturnCallback($this->db->table(...));
        $evidence = new AccountBootstrapEvidence($guard);

        self::assertTrue($this->db->transBegin());
        self::assertSame(BootstrapEligibility::ELIGIBLE, $evidence->getEligibilityUnderGuard());
        $this->users->add(User::invite(
            UserId::generate(),
            EmailAddress::fromString('ordinary@example.test'),
            new DateTimeImmutable()
        ));
        self::assertSame(BootstrapEligibility::OCCUPIED, $evidence->getEligibilityUnderGuard());
        self::assertTrue($this->db->transRollback());
    }

    public function test_bootstrap_memberships_and_grant_marker_survive_fenced_consumption(): void
    {
        $at = new DateTimeImmutable('2026-12-07T10:00:00+00:00');
        $policy = new AccountPolicy($this->db);
        $roles = new AccountRoles($policy);
        $admin = $policy->administrator();
        $member = $this->member($at);
        $user = User::invite(UserId::generate(), EmailAddress::fromString('first@example.test'), $at);
        $user->assignRole($admin->getId(), $at);
        $user->assignRole($member->getId(), $at);
        $secrets = new InvitationSecrets(bin2hex(random_bytes(32)));
        $credential = $secrets->generate();
        $grant = ActivationGrant::issue(
            ActivationOrigin::PRIVATE_INVITATION,
            $user->getId(),
            $credential,
            $at,
            $at->modify('+7 days'),
            $user->getEmail(),
            $secrets->encrypt($credential->toString()),
            bootstrap: true
        );
        $grants = new AccountActivationStore($this->db, $this->users);
        $evidence = new AccountBootstrapEvidence($this->db);
        $deliveryId = $grant->getDelivery()->getId();

        self::assertTrue($this->db->transBegin());
        $roles->add($member);
        self::assertTrue($this->users->addWithRoleAssignments($user, [$admin, $member]));
        self::assertTrue($grants->add($grant));
        $evidence->add(new BootstrapEvidence(SystemId::generate(), $user->getId(), $deliveryId, $at));
        self::assertTrue($this->db->transCommit());

        $stored = $this->users->getById($user->getId());
        self::assertNotNull($stored);
        self::assertTrue($stored->hasRole($admin->getId()));
        self::assertTrue($stored->hasRole($member->getId()));
        self::assertSame(2, $stored->getAuthorizationAssignmentRevision());
        $storedGrant = $grants->getById($grant->getId());
        self::assertNotNull($storedGrant);
        self::assertTrue($storedGrant->isBootstrap());

        $queries = [];
        $recordQuery = static function (Query $query) use (&$queries): void {
            $queries[] = $query->getOriginalQuery();
        };
        self::assertTrue($this->db->transBegin());
        Events::on('DBQuery', $recordQuery);
        try {
            self::assertTrue($grants->replace($storedGrant, $storedGrant->consume($at)));
        } finally {
            Events::removeListener('DBQuery', $recordQuery);
        }
        self::assertTrue($this->db->transCommit());
        self::assertMatchesRegularExpression('/^UPDATE .*account_users.*auth_revision/is', $queries[0] ?? '');
        self::assertTrue($grants->getById($grant->getId())?->isBootstrap());

        self::assertTrue($this->db->table('account_activation_grants')
            ->where('id', $grant->getId()->toString())->delete());
        self::assertTrue($this->db->table('account_users')->where('id', $user->getId()->toString())->delete());
        self::assertTrue($evidence->originalDelivery($user->getId())?->equals($deliveryId));
    }

    public function test_configured_bus_stages_a_reset_through_the_native_handler_service(): void
    {
        $now = new DateTimeImmutable();
        $email = EmailAddress::fromString('request@example.test');
        $pending = User::invite(UserId::generate(), $email, $now);
        $active = clone $pending;
        $active->activate(PasswordHash::fromString(password_hash('synthetic password', PASSWORD_BCRYPT)), $now);
        self::assertTrue($this->db->transBegin());
        $this->users->add($pending);
        self::assertTrue($this->users->replaceAuthenticationAuthorityAndAddRefreshSession(
            $pending,
            $active,
            $this->session($active, $now)
        ));
        self::assertTrue($this->db->transCommit());

        $settings = config(AccountTransport::class);
        $originalKey = $settings->resetKey;
        $settings->resetKey = bin2hex(random_bytes(32));
        $store = new AccountPasswordResetStore($this->db, $this->users);
        $secrets = new PasswordResetSecrets($settings->resetKey);
        Services::resetSingle('fightCommandRouter');
        Services::injectMock('accountRequestPasswordResetHandler', new RequestPasswordResetHandler(
            $this->users,
            $store,
            new CodeIgniterTransactionalUnitOfWork($this->db),
            $secrets,
            $secrets,
            new AccountClock(),
            Services::fightSynchronousEventDispatcher(false)
        ));
        try {
            Services::fightSynchronousCommandBus(false)->execute(new RequestPasswordReset($email));

            self::assertNotNull($store->getLatestByUserId($active->getId()));
        } finally {
            $settings->resetKey = $originalKey;
            Services::resetSingle('fightCommandRouter');
            Services::resetSingle('accountRequestPasswordResetHandler');
        }
    }

    public function test_reset_checks_expiry_and_consumes_once_without_creating_a_session(): void
    {
        $now = new DateTimeImmutable();
        $email = EmailAddress::fromString('recovery@example.test');
        $pending = User::invite(UserId::generate(), $email, $now);
        $active = clone $pending;
        $originalHash = PasswordHash::fromString(password_hash('synthetic old password', PASSWORD_BCRYPT));
        $active->activate($originalHash, $now);
        $session = $this->session($active, $now);
        $store = new AccountPasswordResetStore($this->db, $this->users);
        $oldCredential = PasswordResetCredential::fromString(bin2hex(random_bytes(32)));
        $expired = PasswordResetGrant::issue(
            $active->getId(),
            $oldCredential,
            $now->modify('-2 hours'),
            $now->modify('-1 hour'),
            $email,
            'synthetic sealed material',
            $active->getRecoveryAuthority()
        );
        $currentCredential = PasswordResetCredential::fromString(bin2hex(random_bytes(32)));
        $current = PasswordResetGrant::issue(
            $active->getId(),
            $currentCredential,
            $now,
            $now->modify('+1 hour'),
            $email,
            'synthetic sealed material',
            $active->getRecoveryAuthority()
        );
        self::assertTrue($this->db->transBegin());
        $this->users->add($pending);
        self::assertTrue($this->users->replaceAuthenticationAuthorityAndAddRefreshSession($pending, $active, $session));
        self::assertTrue($store->add($expired));
        self::assertTrue($this->db->transCommit());

        $passwords = new PasswordManagement(
            $this->users,
            $store,
            new SessionRevocationService($this->sessions),
            new CodeIgniterTransactionalUnitOfWork($this->db),
            new AccountClock(),
            new PhpPasswordHasher(PASSWORD_BCRYPT),
            new PhpPasswordValidator(PASSWORD_BCRYPT),
            $originalHash,
            Services::fightSynchronousEventDispatcher(false)
        );
        try {
            $passwords->resetPassword($active->getId(), $oldCredential->toString(), 'synthetic rejected password');
            self::fail('Expired reset unexpectedly succeeded.');
        } catch (AuthenticationRequired) {
            $unchanged = $this->users->getById($active->getId());
            self::assertSame($originalHash->toString(), $unchanged?->getPasswordHash()?->toString());
        }
        self::assertTrue($this->db->transBegin());
        self::assertTrue($store->replaceWithSuccessor($expired, $expired->revoke($now), $current));
        self::assertTrue($this->db->transCommit());
        $passwords->resetPassword($active->getId(), $currentCredential->toString(), 'synthetic replacement password');

        $updated = $this->users->getById($active->getId());
        self::assertSame(2, $updated?->getAuthenticationVersion());
        self::assertTrue($store->getById($current->getId())?->isConsumed());
        self::assertTrue($this->sessions->getById($session->getId())?->isRevoked());
        self::assertSame(1, $this->db->table('account_sessions')->countAllResults());
        try {
            $passwords->resetPassword($active->getId(), $currentCredential->toString(), 'synthetic replay password');
            self::fail('Consumed reset unexpectedly succeeded.');
        } catch (AuthenticationRequired) {
            self::assertSame(2, $this->users->getById($active->getId())?->getAuthenticationVersion());
        }
    }

    public function test_wrong_current_password_is_not_correctable_after_admitted_session_is_revoked(): void
    {
        $now = new DateTimeImmutable();
        $pending = User::invite(UserId::generate(), EmailAddress::fromString('change@example.test'), $now);
        $active = clone $pending;
        $hash = PasswordHash::fromString(password_hash('synthetic original', PASSWORD_BCRYPT));
        $active->activate($hash, $now);
        $session = $this->session($active, $now);
        self::assertTrue($this->db->transBegin());
        $this->users->add($pending);
        self::assertTrue($this->users->replaceAuthenticationAuthorityAndAddRefreshSession($pending, $active, $session));
        self::assertTrue($this->db->transCommit());

        $principal = new AuthenticatedUserPrincipal(
            $active->getId(),
            $session->getId(),
            $active->getAuthenticationVersion(),
            [],
            []
        );
        self::assertTrue($this->db->transBegin());
        self::assertTrue($this->sessions->replace($session, $session->revoke()));
        self::assertTrue($this->db->transCommit());

        $users = new AccountUserStore($this->db, $principal);
        $passwords = new PasswordManagement(
            $users,
            new AccountPasswordResetStore($this->db, $users),
            new SessionRevocationService($this->sessions),
            new CodeIgniterTransactionalUnitOfWork($this->db),
            new AccountClock(),
            new PhpPasswordHasher(PASSWORD_BCRYPT),
            new PhpPasswordValidator(PASSWORD_BCRYPT),
            $hash,
            Services::fightSynchronousEventDispatcher(false)
        );

        $this->expectException(AuthenticationRequired::class);
        $passwords->changePassword($active->getId(), 'synthetic wrong password', 'synthetic replacement');
    }

    public function test_directory_orders_before_paging_and_retains_count_on_an_empty_page(): void
    {
        $at = new DateTimeImmutable('2026-12-07T10:00:00.123456+00:00');
        $this->db->transBegin();
        foreach ([3, 2, 1] as $index) {
            $created = $index === 2 ? $at->modify('-1 microsecond') : $at;
            $id = UserId::fromString('22222222-2222-4222-8222-22222222222'.$index);
            $this->users->add(User::invite($id, EmailAddress::fromString('user'.$index.'@example.test'), $created));
        }
        self::assertTrue($this->db->transCommit());

        $first = $this->users->getAll(Pagination::strict(1, 2, ['Created' => 'ASC']));
        $second = $this->users->getAll(Pagination::strict(2, 2, ['Created' => 'ASC']));
        $empty = $this->users->getAll(Pagination::strict(3, 2, ['ID' => 'DESC']));
        $ids = $this->users->getAll(Pagination::strict(2, 2, ['ID' => 'DESC']));

        self::assertSame(['user2@example.test', 'user1@example.test'], array_map(
            static fn(User $user): string => $user->getEmail()->toString(),
            $first->records()->toArray()
        ));
        self::assertSame('user3@example.test', $second->records()->toArray()[0]->getEmail()->toString());
        self::assertSame('user1@example.test', $ids->records()->toArray()[0]->getEmail()->toString());
        self::assertSame([], $empty->records()->toArray());
        self::assertSame(3, $empty->totalRecords());
    }

    public function test_only_a_terminal_activation_can_be_superseded_and_history_stays_addressable(): void
    {
        $at = new DateTimeImmutable();
        $secrets = new InvitationSecrets(bin2hex(random_bytes(32)));
        $email = EmailAddress::fromString('restored@example.test');
        $user = User::invite(UserId::generate(), $email, $at);
        $issue = static function () use ($user, $email, $at, $secrets): ActivationGrant {
            $credential = $secrets->generate();

            return ActivationGrant::issue(
                ActivationOrigin::PRIVATE_INVITATION,
                $user->getId(),
                $credential,
                $at,
                $at->modify('+1 day'),
                $email,
                $secrets->encrypt($credential->toString())
            );
        };
        $initial = $issue();
        $next = $issue();
        $grants = new AccountActivationStore($this->db, $this->users);
        $this->db->transBegin();
        $this->users->add($user);
        self::assertTrue($grants->addSuccessor($initial));
        self::assertFalse($grants->addSuccessor($next));
        self::assertTrue($grants->replace($initial, $initial->consume($at->modify('+1 minute'))));
        self::assertTrue($grants->addSuccessor($next));
        self::assertTrue($this->db->transCommit());

        self::assertTrue($grants->getById($initial->getId())?->isConsumed());
        self::assertSame($next->getId()->toString(), $grants->getLatestByUserId($user->getId())?->getId()->toString());
    }

    public function test_lifecycle_write_rejects_a_stale_target_under_current_actor_authority(): void
    {
        $at = new DateTimeImmutable();
        $hash = PasswordHash::fromString(password_hash('synthetic original', PASSWORD_BCRYPT));
        $policy = new AccountPolicy($this->db);
        $role = $policy->administrator();
        $actor = User::invite(UserId::generate(), EmailAddress::fromString('admin@example.test'), $at);
        $actor->assignRole($role->getId(), $at);
        $member = $this->member($at);
        $actor->assignRole($member->getId(), $at);
        $activeActor = clone $actor;
        $activeActor->activate($hash, $at);
        $actorSession = $this->session($activeActor, $at);
        $target = User::invite(UserId::generate(), EmailAddress::fromString('target@example.test'), $at);
        $activeTarget = clone $target;
        $activeTarget->activate($hash, $at);
        $this->db->transBegin();
        $policy->addMember($member);
        self::assertTrue($this->users->addWithRoleAssignments($actor, [$role, $member]));
        $this->users->add($target);
        self::assertTrue($this->users->replaceAuthenticationAuthorityAndAddRefreshSession(
            $actor,
            $activeActor,
            $actorSession
        ));
        self::assertTrue($this->users->replaceAuthenticationAuthority($target, $activeTarget));
        self::assertTrue($this->db->transCommit());

        $principal = new AuthenticatedUserPrincipal($actor->getId(), $actorSession->getId(), 1, [], []);
        $resolver = new AuthoritativePrincipalResolver(
            $this->users,
            $this->sessions,
            new AccountRoles($policy),
            new AccountPermissions($policy),
            new AccountClock()
        );
        $store = new AccountUserStore($this->db, lifecycleFence: new AccountUserLifecycleFence(
            $this->db,
            $resolver,
            $principal,
            PermissionName::fromString(AccountPermissions::DISABLE_USERS)
        ));
        $loser = clone $activeTarget;
        $loser->disable($at);
        $this->db->table('account_users')->where('id', $target->getId()->toString())->update(['auth_revision' => 2]);

        $this->db->transBegin();
        $this->expectException(PreconditionFailed::class);
        try {
            $store->replaceLifecycleState($activeTarget, $loser);
        } finally {
            $this->db->transRollback();
            $unchanged = $this->users->getById($target->getId());
            self::assertNotNull($unchanged);
            self::assertSame(UserState::ACTIVE, $unchanged->getState());
            self::assertSame(2, $unchanged->getAuthenticationAuthorityRevision());
        }
    }

    /**
     * Defines the managed baseline for a fresh catalog
     */
    private function member(DateTimeImmutable $at): Role
    {
        return Role::defineManaged(
            RoleId::fromString(AccountPolicy::MEMBER_ROLE_ID),
            RoleName::fromString(AccountPolicy::MEMBER_ROLE_NAME),
            [],
            $at
        );
    }

    /**
     * Creates a new session for the given User authority
     */
    private function session(User $user, DateTimeImmutable $at): RefreshSession
    {
        return RefreshSession::start(
            RefreshSessionId::generate(),
            $user->getId(),
            RefreshCredential::fromString(bin2hex(random_bytes(32))),
            $at,
            $at->modify('+1 hour'),
            $at->modify('+2 hours'),
            $user->getAuthenticationVersion(),
            false
        );
    }
}
