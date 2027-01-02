<?php

declare(strict_types=1);

namespace App\Persistence;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;
use RuntimeException;

/**
 * Class AccountPolicy
 *
 * Owns the starter's fixed managed role definitions and their installed state.
 */
final readonly class AccountPolicy
{
    public const ROLE_ID = '3ca97eff-bd60-46c6-b014-b48537a60673';
    public const string MEMBER_ROLE_ID = '01a132ed-a1d6-4d5a-ba84-55c8cafc8f43';
    public const string MEMBER_ROLE_NAME = 'ROLE_USER';
    public const READ_SELF_ID = '0b614ae7-7976-49bc-a580-295d6ddcb2d3';

    /**
     * Constructs AccountPolicy
     *
     * @phpstan-param BaseConnection<*, *> $db
     */
    public function __construct(private BaseConnection $db)
    {
    }

    /**
     * Reads the managed role installed by the account migration
     */
    public function administrator(): Role
    {
        $role = $this->role(self::ROLE_ID, Role::SUPER_ADMIN_NAME, array_keys(AccountPermissions::MANAGED));

        return $role ?? throw new RuntimeException('The initial account policy is not installed.');
    }

    /**
     * Reads the default member role after it has been installed
     */
    public function member(): ?Role
    {
        return $this->role(self::MEMBER_ROLE_ID, self::MEMBER_ROLE_NAME, []);
    }

    /**
     * Stores only the supported (permission-free) default role during bootstrap
     */
    public function addMember(Role $role): void
    {
        if (
            $this->db->transDepth !== 1 || $role->getId()->toString() !== self::MEMBER_ROLE_ID
            || $role->getName()->toString() !== self::MEMBER_ROLE_NAME || !$role->isManaged()
            || $role->getPermissionIds() !== [] || $role->getUpdatedAt() != $role->getCreatedAt()
        ) {
            throw new LogicException('Only the initial managed member role can be installed.');
        }
        if (
            !$this->db->table('account_policy')->insert([
            'id'            => self::MEMBER_ROLE_ID,
            'role_revision' => $role->getRevision()->toString(),
            'created_at'    => StoredRefreshSession::instant($role->getCreatedAt())
            ])
        ) {
            throw new RuntimeException('Could not install the managed member role.');
        }
    }

    /**
     * Reads the administrator already reserved by an explicit setup
     */
    public function reservedAdministrator(): ?UserId
    {
        $result = $this->db->table('account_policy')->where('id', self::ROLE_ID)->get();
        if (!$result instanceof BaseResult || ($row = $result->getRowArray()) === null) {
            throw new RuntimeException('The initial account policy is not installed.');
        }

        if ($row['reserved_user'] === null) {
            return null;
        }

        return UserId::fromString(StoredRefreshSession::text($row['reserved_user']));
    }

    /**
     * Acquires locks on stored Role definitions before reading their complete state
     *
     * @param string[] $ids
     * @param boolean  $reserveAdministrator
     *
     * @phpstan-param list<string> $ids
     */
    public function fenceReferences(array $ids, bool $reserveAdministrator): bool
    {
        $platform = $this->db->getPlatform();
        $table = $this->db->protectIdentifiers('account_policy', true);
        if ($platform === 'SQLite3') {
            $locked = $this->db->table('account_policy')->whereIn('id', $ids)
                ->set('role_revision', 'role_revision', false)->update();
        } else {
            // Enter the bootstrap guard's catalog-before-Users lock order, even when only reading Roles.
            if ($platform === 'Postgre' && !$this->db->query("LOCK TABLE $table IN ROW EXCLUSIVE MODE")) {
                throw new RuntimeException('Could not fence the account policy.');
            }
            $lock = $reserveAdministrator ? 'UPDATE' : 'SHARE';
            $locked = $this->db->query("SELECT id FROM $table WHERE id IN ? ORDER BY id FOR $lock", [$ids]);
        }
        if (!$locked) {
            throw new RuntimeException('Could not fence the managed Role references.');
        }

        return ($locked instanceof BaseResult ? $locked->getNumRows() : $this->db->affectedRows()) === count($ids);
    }

    /**
     * Assigns the initial role for one identity without releasing the fence before commit
     */
    public function reserveAdministrator(Role $expected, UserId $userId): bool
    {
        if ($this->db->transDepth !== 1) {
            throw new LogicException('An administrator reservation requires a single owning transaction.');
        }
        if (!$this->administrator()->hasSameState($expected)) {
            return false;
        }
        $updated = $this->db->table('account_policy')->where([
            'id'            => self::ROLE_ID,
            'role_revision' => $expected->getRevision()->toString(),
            'reserved_user' => null
        ])->update(['reserved_user' => $userId->toString()]);
        if (!$updated) {
            throw new RuntimeException('Could not reserve the initial administrator.');
        }

        return $this->db->affectedRows() === 1;
    }

    /**
     * Reads the persisted incarnation of one fixed role definition
     *
     * @param string   $id
     * @param string   $name
     * @param string[] $permissionIds
     *
     * @phpstan-param list<string> $permissionIds
     */
    private function role(string $id, string $name, array $permissionIds): ?Role
    {
        $result = $this->db->table('account_policy')->where('id', $id)->get();
        if (!$result instanceof BaseResult) {
            throw new RuntimeException('Could not read the installed account policy.');
        }
        $row = $result->getRowArray();
        if ($row === null) {
            return null;
        }
        $created = StoredRefreshSession::readInstant($row['created_at']);

        return Role::reconstitute(
            RoleId::fromString($id),
            RoleName::fromString($name),
            array_map(PermissionId::fromString(...), $permissionIds),
            true,
            $created,
            $created,
            RoleRevision::fromString(StoredRefreshSession::text($row['role_revision']))
        );
    }
}
