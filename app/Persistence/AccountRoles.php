<?php

declare(strict_types=1);

namespace App\Persistence;

use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;

/**
 * Class AccountRoles
 */
final readonly class AccountRoles implements RoleRepository
{
    /**
     * Constructs AccountRoles
     */
    public function __construct(private AccountPolicy $policy)
    {
    }

    /**
     * @inheritDoc
     */
    public function getById(RoleId $id): ?Role
    {
        return $id->toString() === AccountPolicy::ROLE_ID ? $this->policy->administrator() : null;
    }

    /**
     * @inheritDoc
     */
    public function getByName(RoleName $name): ?Role
    {
        return $name->toString() === Role::SUPER_ADMIN_NAME ? $this->policy->administrator() : null;
    }

    /**
     * @inheritDoc
     */
    public function getByIds(array $ids): array
    {
        $administrator = RoleId::fromString(AccountPolicy::ROLE_ID);

        return array_any($ids, $administrator->equals(...)) ? [$this->policy->administrator()] : [];
    }

    /**
     * @inheritDoc
     */
    public function getManaged(): array
    {
        return [$this->policy->administrator()];
    }

    /**
     * @inheritDoc
     */
    public function getContainingPermission(PermissionId $id): array
    {
        return isset(AccountPermissions::MANAGED[$id->toString()]) ? $this->getManaged() : [];
    }

    /**
     * @inheritDoc
     */
    public function getAll(Pagination $pagination): ResultSet
    {
        throw new LogicException('Role administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function add(Role $role): void
    {
        throw new LogicException('Role administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function validatePermissionReference(PermissionId $permissionId): bool
    {
        throw new LogicException('Role administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function validateCustomPermissionGrant(Permission $expected): bool
    {
        throw new LogicException('Role administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function validateCurrent(Role $expected): bool
    {
        throw new LogicException('Role administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function replace(Role $expected, Role $replacement): bool
    {
        throw new LogicException('Role administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function remove(Role $role): bool
    {
        throw new LogicException('Role administration is not configured.');
    }
}
