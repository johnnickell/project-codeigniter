<?php

declare(strict_types=1);

namespace App\Persistence;

use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;

/**
 * Class AccountPermissions
 */
final readonly class AccountPermissions implements PermissionRepository
{
    public const string READ_SELF = 'READ_SELF_ACCOUNT';
    public const string READ_OWN_SESSIONS = 'READ_OWN_SESSIONS';
    public const string DELETE_OWN_SESSIONS = 'DELETE_OWN_SESSIONS';
    public const string READ_USERS = 'READ_USERS';
    public const string INVITE_USERS = 'INVITE_USERS';
    public const string ENABLE_USERS = 'ENABLE_USERS';
    public const string DISABLE_USERS = 'DISABLE_USERS';
    public const string RESTORE_USERS = 'RESTORE_USERS';
    public const array MANAGED = [
        AccountPolicy::READ_SELF_ID            => self::READ_SELF,
        'd348270d-ec0b-401f-a92c-3b4003dda8bd' => self::READ_OWN_SESSIONS,
        '0a27bf03-a47e-4176-a605-abbd521faaf7' => self::DELETE_OWN_SESSIONS,
        'cba2322a-1ca1-4f3c-a6c6-c8f37e82b27b' => self::READ_USERS,
        'e65750a7-98a7-4b14-a1b1-3059bb1a354e' => self::INVITE_USERS,
        '61a63594-8ee8-47c7-a531-e804d8989449' => self::ENABLE_USERS,
        'b48055b9-678b-483b-ab56-2c8585975e66' => self::DISABLE_USERS,
        '127045ba-20a9-4a3a-8125-c2ad5d11e0e9' => self::RESTORE_USERS
    ];

    /**
     * Constructs AccountPermissions
     */
    public function __construct(private AccountPolicy $policy)
    {
    }

    /**
     * @inheritDoc
     */
    public function getById(PermissionId $id): ?Permission
    {
        $name = self::MANAGED[$id->toString()] ?? null;

        return $name === null ? null : $this->managed($id, $name);
    }

    /**
     * @inheritDoc
     */
    public function getByName(PermissionName $name): ?Permission
    {
        $id = array_search($name->toString(), self::MANAGED, true);

        return $id === false ? null : $this->managed(PermissionId::fromString($id), $name->toString());
    }

    /**
     * @inheritDoc
     */
    public function getByIds(array $ids): array
    {
        $permissions = [];
        foreach ($ids as $id) {
            $permission = $this->getById($id);
            if ($permission !== null) {
                $permissions[$id->toString()] = $permission;
            }
        }

        return array_values($permissions);
    }

    /**
     * @inheritDoc
     */
    public function getManaged(): array
    {
        return $this->getByIds(array_map(PermissionId::fromString(...), array_keys(self::MANAGED)));
    }

    /**
     * @inheritDoc
     */
    public function getAll(Pagination $pagination): ResultSet
    {
        throw new LogicException('Permission administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function add(Permission $permission): void
    {
        throw new LogicException('Permission administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function hasFeatureReference(PermissionId $id): bool
    {
        throw new LogicException('Features are not configured.');
    }

    /**
     * @inheritDoc
     */
    public function replace(Permission $expected, Permission $replacement): bool
    {
        throw new LogicException('Permission administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function remove(Permission $permission): bool
    {
        throw new LogicException('Permission administration is not configured.');
    }

    /**
     * Reads a version-controlled account permission from the installed policy
     */
    private function managed(PermissionId $id, string $name): Permission
    {
        return Permission::defineManaged(
            $id,
            PermissionName::fromString($name),
            PermissionTier::ADMIN_SAFE,
            $this->policy->administrator()->getCreatedAt()
        );
    }
}
