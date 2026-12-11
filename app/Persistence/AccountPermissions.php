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
        return $id->toString() === AccountPolicy::READ_SELF_ID ? $this->readSelf() : null;
    }

    /**
     * @inheritDoc
     */
    public function getByName(PermissionName $name): ?Permission
    {
        return $name->toString() === self::READ_SELF ? $this->readSelf() : null;
    }

    /**
     * @inheritDoc
     */
    public function getByIds(array $ids): array
    {
        $read = PermissionId::fromString(AccountPolicy::READ_SELF_ID);

        return array_any($ids, $read->equals(...)) ? [$this->readSelf()] : [];
    }

    /**
     * @inheritDoc
     */
    public function getManaged(): array
    {
        return [$this->readSelf()];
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
     * Reads the version-controlled account permission from the installed policy
     */
    private function readSelf(): Permission
    {
        return Permission::defineManaged(
            PermissionId::fromString(AccountPolicy::READ_SELF_ID),
            PermissionName::fromString(self::READ_SELF),
            PermissionTier::ADMIN_SAFE,
            $this->policy->administrator()->getCreatedAt()
        );
    }
}
