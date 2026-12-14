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
 * Owns the immutable initial policy and its single first-administrator reservation.
 */
final readonly class AccountPolicy
{
    public const ROLE_ID = '3ca97eff-bd60-46c6-b014-b48537a60673';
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
        $result = $this->db->table('account_policy')->where('id', self::ROLE_ID)->get();
        if (!$result instanceof BaseResult || ($row = $result->getRowArray()) === null) {
            throw new RuntimeException('The initial account policy is not installed.');
        }
        $created = StoredRefreshSession::readInstant($row['created_at']);

        return Role::reconstitute(
            RoleId::fromString(self::ROLE_ID),
            RoleName::fromString(Role::SUPER_ADMIN_NAME),
            array_map(PermissionId::fromString(...), array_keys(AccountPermissions::MANAGED)),
            true,
            $created,
            $created,
            RoleRevision::fromString($row['role_revision'])
        );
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
}
