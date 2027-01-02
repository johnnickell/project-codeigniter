<?php

declare(strict_types=1);

namespace App\Persistence;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetRevocationService;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\Exception\DuplicateEmailException;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\PreconditionFailed;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;
use RuntimeException;

/**
 * Class AccountUserStore
 *
 * Persists account setup, authentication authority and the bounded Users directory.
 */
final readonly class AccountUserStore implements UserRepository
{
    private AccountSessionStore $sessions;

    /**
     * Constructs AccountUserStore
     *
     * @param BaseConnection $db
     *
     * @phpstan-param BaseConnection<*, *> $db
     */
    public function __construct(
        private BaseConnection $db,
        private ?AuthenticatedUserPrincipal $passwordChangePrincipal = null,
        private ?AccountUserLifecycleFence $lifecycleFence = null
    ) {
        $this->sessions = new AccountSessionStore($db);
    }

    /**
     * @inheritDoc
     */
    public function getById(UserId $id): ?User
    {
        return $this->read('id', $id->toString());
    }

    /**
     * Reads the current canonical email claim
     *
     * @phpstan-impure
     */
    public function getByEmail(EmailAddress $email): ?User
    {
        return $this->read('email_digest', hash('sha256', $email->canonical()));
    }

    /**
     * @inheritDoc
     */
    public function add(User $user): void
    {
        if ($user->getRoleIds() !== []) {
            throw new LogicException('A role-bound invitation requires the policy reservation.');
        }
        $this->insertInvitation($user);
    }

    /**
     * @inheritDoc
     */
    public function replaceAuthenticationAuthorityAndAddRefreshSession(
        User $expected,
        User $replacement,
        RefreshSession $refreshSession
    ): bool {
        if (
            !$refreshSession->getUserId()->equals($replacement->getId())
            || $refreshSession->getAuthenticationVersion() !== $replacement->getAuthenticationVersion()
            || $refreshSession->isRevoked() || $refreshSession->getRevision() !== 0
            || !$this->replaceAuthenticationAuthority($expected, $replacement)
        ) {
            return false;
        }
        $this->sessions->add($refreshSession);

        return true;
    }

    /**
     * Replaces the complete authentication state with one authority revision advance
     */
    public function replaceAuthenticationAuthority(User $expected, User $replacement): bool
    {
        $this->requireTransaction();
        if (
            $this->outsideSlice($expected) || $this->outsideSlice($replacement)
            || !in_array($expected->getState(), [UserState::PENDING_ACTIVATION, UserState::ACTIVE], true)
            || $replacement->getState() !== UserState::ACTIVE || $replacement->getPasswordHash() === null
        ) {
            return false;
        }

        $stored = $this->lockRecoveryUser($expected->getId());
        if (
            $stored === null || $this->row($stored) !== $this->row($expected) || !$this->currentChangeSession($stored)
        ) {
            return false;
        }
        $next = clone $stored;
        $changesVersion = $replacement->getAuthenticationVersion() === $stored->getAuthenticationVersion() + 1;
        if ($next->getState() === UserState::PENDING_ACTIVATION) {
            $next->activate($replacement->getPasswordHash(), $replacement->getUpdatedAt());
        } elseif ($changesVersion) {
            $next->changePassword($replacement->getPasswordHash(), $replacement->getUpdatedAt());
        } else {
            $next->recordSuccessfulLogin($replacement->getUpdatedAt(), $replacement->getPasswordHash());
        }
        $row = $this->row($next);
        if ($row !== $this->row($replacement)) {
            return false;
        }
        $updated = $this->db->table('account_users')->where([
            'id'            => $stored->getId()->toString(),
            'auth_revision' => $stored->getAuthenticationAuthorityRevision()
        ])->update([
            'state'         => $row['state'],
            'updated_at'    => $row['updated_at'],
            'password_hash' => $row['password_hash'],
            'auth_revision' => $row['auth_revision'],
            'auth_version'  => $row['auth_version']
        ]);
        if (!$updated) {
            throw new RuntimeException('Could not replace account authority.');
        }

        if ($this->db->affectedRows() !== 1) {
            return false;
        }
        if ($changesVersion) {
            new PasswordResetRevocationService(new AccountPasswordResetStore($this->db, $this))->revokeFor(
                $stored->getId(),
                $replacement->getUpdatedAt()
            );
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    public function hasRoleAssignment(RoleId $roleId): bool
    {
        $column = $roleId->toString() === AccountPolicy::MEMBER_ROLE_ID ? 'member_role_id' : 'role_id';

        return $this->read($column, $roleId->toString()) !== null;
    }

    /**
     * @inheritDoc
     */
    public function validateRoleAssignmentReference(RoleId $roleId): bool
    {
        $this->requireTransaction();

        return new AccountRoles(new AccountPolicy($this->db))->getById($roleId) !== null;
    }

    /**
     * @inheritDoc
     */
    public function replaceRoleAssignments(User $expected, User $replacement): bool
    {
        throw new LogicException('Account role storage is not configured.');
    }

    /**
     * Inserts an invitation while holding its complete managed Role references
     *
     * @param User   $user
     * @param Role[] $expectedRoles
     *
     * @phpstan-param list<Role> $expectedRoles
     */
    public function addWithRoleAssignments(User $user, array $expectedRoles): bool
    {
        $this->requireTransaction();
        $policy = new AccountPolicy($this->db);
        $roles = new AccountRoles($policy);
        if (
            $this->outsideSlice($user) || !$user->hasRole(RoleId::fromString(AccountPolicy::MEMBER_ROLE_ID))
            || count($expectedRoles) !== count($user->getRoleIds())
        ) {
            return false;
        }
        $references = [];
        foreach ($expectedRoles as $expected) {
            $id = $expected->getId();
            if (isset($references[$id->toString()]) || !$user->hasRole($id)) {
                return false;
            }
            $references[$id->toString()] = $expected;
        }
        $administrator = $references[AccountPolicy::ROLE_ID] ?? null;
        if (!$policy->fenceReferences(array_keys($references), $administrator !== null)) {
            return false;
        }
        foreach ($references as $expected) {
            if ($roles->getById($expected->getId())?->hasSameState($expected) !== true) {
                return false;
            }
        }
        if ($administrator !== null && !$policy->reserveAdministrator($administrator, $user->getId())) {
            return false;
        }
        $this->insertInvitation($user);

        return true;
    }

    /**
     * @inheritDoc
     */
    public function validateRecoveryAuthority(User $expected): bool
    {
        $current = $this->lockRecoveryUser($expected->getId());

        return $current?->getState() === UserState::ACTIVE && $this->row($current) === $this->row($expected)
            && $this->currentChangeSession($current);
    }

    /**
     * Acquires the User fence before reading reset or password authority
     */
    public function lockRecoveryUser(UserId $id): ?User
    {
        $this->requireTransaction();
        $locked = $this->db->table('account_users')->where('id', $id->toString())
            ->set('auth_revision', 'auth_revision', false)->update();
        if (!$locked) {
            throw new RuntimeException('Could not lock account recovery authority.');
        }

        return $this->getById($id);
    }

    /**
     * @inheritDoc
     */
    public function replaceEmailChangeReservation(User $expected, User $replacement): bool
    {
        throw new LogicException('Account email-change administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function replaceEmailChangeConfirmation(User $expected, User $replacement): bool
    {
        throw new LogicException('Account email-change administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function replacePendingInvitationEmail(User $expected, User $replacement): bool
    {
        throw new LogicException('Invitation administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function replacePendingRegistration(User $expected, User $replacement): bool
    {
        throw new LogicException('Public registration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function replaceLifecycleState(User $expected, User $replacement): bool
    {
        $this->requireTransaction();
        $fence = $this->lifecycleFence ?? throw new LogicException('Account lifecycle authority is required.');
        $stored = $fence->lock($this, $expected->getId());
        if ($stored === null || $this->row($stored) !== $this->row($expected)) {
            throw new PreconditionFailed();
        }
        $row = $this->row($replacement);
        $changes = array_intersect_key($row, array_flip(['state', 'updated_at', 'auth_version', 'password_hash']));
        if (array_replace($this->row($stored), $changes) !== $row) {
            throw new LogicException('A lifecycle operation cannot change other account fields.');
        }
        if (!$this->db->table('account_users')->where('id', $expected->getId()->toString())->update($changes)) {
            throw new RuntimeException('Could not replace account lifecycle state.');
        }

        return $this->db->affectedRows() === 1;
    }

    /**
     * @inheritDoc
     */
    public function getAll(Pagination $pagination): ResultSet
    {
        $ordering = $pagination->orderings();
        $column = match (array_key_first($ordering)) {
            null, 'Created' => 'created_at',
            'ID' => 'id',
            default => throw new LogicException('Unsupported Users ordering.')
        };
        $direction = reset($ordering) ?: Pagination::ASC;
        $count = $this->db->table('account_users')->select('COUNT(*) AS total_records', false);
        $page = $this->db->table('account_users')->orderBy($column, $direction)->orderBy('id', 'ASC')
            ->limit($pagination->limit(), $pagination->offset())->getCompiledSelect();
        // One statement keeps the total attached to the page, even beyond the last row.
        $result = $this->db->newQuery()->fromSubquery($count, 'totals')->select('totals.total_records, u.*')
            ->join('('.$page.') u', '1 = 1', 'left', false)
            ->orderBy('u.'.$column, $direction)->orderBy('u.id', 'ASC')->get();
        if (!$result instanceof BaseResult) {
            throw new RuntimeException('Could not read the Users page.');
        }
        $rows = $result->getResultArray();
        $total = StoredRefreshSession::integer($rows[0]['total_records'] ?? null);
        $users = ArrayList::of(User::class);
        foreach ($rows as $row) {
            if ($row['id'] !== null) {
                $users->add(StoredAccountUser::fromRow($row));
            }
        }

        return ResultSet::strict($pagination->page(), $pagination->perPage(), $total, $users);
    }

    /**
     * Inserts a pristine invitation inside the caller transaction
     */
    private function insertInvitation(User $user): void
    {
        $this->requireTransaction();
        if (
            $this->outsideSlice($user) || $user->getState() !== UserState::PENDING_ACTIVATION
            || $user->getPasswordHash() !== null || $user->getAuthenticationAuthorityRevision() !== 0
        ) {
            throw new LogicException('Only a pristine invitation identity may be inserted.');
        }
        if ($this->getByEmail($user->getEmail()) !== null) {
            throw new DuplicateEmailException('The account email is already claimed.');
        }

        $users = $this->db->table('account_users');
        $row = $this->row($user);
        if ($this->db->getPlatform() === 'Postgre') {
            // PostgreSQL cannot re-read the competing email after a uniqueness error aborts the transaction.
            if ($users->ignore(true)->insert($row)) {
                if ($this->db->affectedRows() === 1) {
                    return;
                }
                if ($this->getByEmail($user->getEmail()) !== null) {
                    throw new DuplicateEmailException('The account email is already claimed.');
                }
            }

            throw new RuntimeException('Could not insert the account identity.');
        }

        $exception = null;
        try {
            if ($users->insert($row)) {
                return;
            }
        } catch (DatabaseException $failure) {
            $exception = $failure;
        }

        // The unique index, not the early read, resolves concurrent inserts.
        $error = $this->db->error();
        $code = (int) ($exception?->getCode() ?: $error['code']);
        if (in_array($code, [19, 1062], true) && $this->getByEmail($user->getEmail()) !== null) {
            throw new DuplicateEmailException('The account email is already claimed.');
        }
        throw new RuntimeException('Could not insert the account identity.');
    }

    /**
     * Reads one identity by a unique key
     */
    private function read(string $key, string $value): ?User
    {
        $result = $this->db->table('account_users')->where($key, $value)->get();
        if (!$result instanceof BaseResult) {
            throw new RuntimeException('Could not read the account identity.');
        }
        $row = $result->getRowArray();

        return $row === null ? null : StoredAccountUser::fromRow($row);
    }

    /**
     * Checks the admitted session under a write fence before a password change
     */
    private function currentChangeSession(User $expected): bool
    {
        $principal = $this->passwordChangePrincipal;
        if ($principal === null) {
            return true;
        }
        if (
            !$principal->getUserId()->equals($expected->getId())
            || $principal->getAuthenticationVersion() !== $expected->getAuthenticationVersion()
        ) {
            return false;
        }
        $id = $principal->getRefreshSessionId();
        if (
            !$this->db->table('account_sessions')->where('id', $id->toString())
            ->set('revision', 'revision', false)->update()
        ) {
            throw new RuntimeException('Could not lock the admitted account session.');
        }
        $session = $this->sessions->getById($id);

        return $session !== null && $session->getUserId()->equals($expected->getId())
            && $session->getAuthenticationVersion() === $principal->getAuthenticationVersion()
            && $session->isUsableAt(new DateTimeImmutable());
    }

    /**
     * Rejects any state not represented by this schema
     */
    private function outsideSlice(User $user): bool
    {
        $roles = array_map(static fn (RoleId $id): string => $id->toString(), $user->getRoleIds());

        sort($roles);

        $allowed = [[], [AccountPolicy::MEMBER_ROLE_ID], [AccountPolicy::MEMBER_ROLE_ID, AccountPolicy::ROLE_ID]];

        return !in_array($roles, $allowed, true)
            || $user->getAuthorizationAssignmentRevision() !== count($roles)
            || $user->getPendingEmailChange() !== null || $user->getEmailChangeReservationRevision() !== 0
            || $user->getCanonicalEmailRevision() !== 0;
    }

    /**
     * Projects the complete supported identity state
     *
     * @return array{id: string, email: string, email_digest: string, state: string, created_at: string,
     *     updated_at: string, password_hash: ?string, auth_revision: int, auth_version: int,
     *     role_id: ?string, member_role_id: ?string, role_revision: int}
     */
    private function row(User $user): array
    {
        $admin = AccountPolicy::ROLE_ID;
        $member = AccountPolicy::MEMBER_ROLE_ID;

        return [
            'id'             => $user->getId()->toString(),
            'email'          => $user->getEmail()->toString(),
            'email_digest'   => hash('sha256', $user->getEmail()->canonical()),
            'state'          => $user->getState()->value,
            'created_at'     => StoredRefreshSession::instant($user->getCreatedAt()),
            'updated_at'     => StoredRefreshSession::instant($user->getUpdatedAt()),
            'password_hash'  => $user->getPasswordHash()?->toString(),
            'auth_revision'  => $user->getAuthenticationAuthorityRevision(),
            'auth_version'   => $user->getAuthenticationVersion(),
            'role_id'        => $user->hasRole(RoleId::fromString($admin)) ? $admin : null,
            'member_role_id' => $user->hasRole(RoleId::fromString($member)) ? $member : null,
            'role_revision'  => $user->getAuthorizationAssignmentRevision()
        ];
    }

    /**
     * Requires the same caller-owned transaction as session persistence
     */
    private function requireTransaction(): void
    {
        if ($this->db->transDepth !== 1) {
            throw new LogicException('An account identity write requires a single owning transaction.');
        }
    }
}
