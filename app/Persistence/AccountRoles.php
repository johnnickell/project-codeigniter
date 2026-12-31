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
        return match ($id->toString()) {
            AccountPolicy::ROLE_ID => $this->policy->administrator(),
            AccountPolicy::MEMBER_ROLE_ID => $this->policy->member(),
            default => null
        };
    }

    /**
     * @inheritDoc
     */
    public function getByName(RoleName $name): ?Role
    {
        return match ($name->toString()) {
            Role::SUPER_ADMIN_NAME => $this->policy->administrator(),
            AccountPolicy::MEMBER_ROLE_NAME => $this->policy->member(),
            default => null
        };
    }

    /**
     * @inheritDoc
     */
    public function getByIds(array $ids): array
    {
        $roles = [];
        foreach ($ids as $id) {
            $role = $this->getById($id);
            if ($role !== null) {
                $roles[$id->toString()] = $role;
            }
        }

        return array_values($roles);
    }

    /**
     * @inheritDoc
     */
    public function getManaged(): array
    {
        $member = $this->policy->member();

        return $member === null ? [$this->policy->administrator()] : [$this->policy->administrator(), $member];
    }

    /**
     * @inheritDoc
     */
    public function getContainingPermission(PermissionId $id): array
    {
        return isset(AccountPermissions::MANAGED[$id->toString()]) ? [$this->policy->administrator()] : [];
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
        $this->policy->addMember($role);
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
