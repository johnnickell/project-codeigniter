<?php

declare(strict_types=1);

namespace App\Persistence;

use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use RuntimeException;

/**
 * Class StoredAccountUser
 */
final class StoredAccountUser extends User
{
    /**
     * Restores an account through the released constructor
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $email = EmailAddress::fromString(StoredRefreshSession::text($row['email']));
        $state = UserState::from(StoredRefreshSession::text($row['state']));
        $hash = $row['password_hash'] === null ? null : PasswordHash::fromString(
            StoredRefreshSession::text($row['password_hash'])
        );
        if (
            !hash_equals(StoredRefreshSession::text($row['email_digest']), hash('sha256', $email->canonical()))
            || ($state === UserState::PENDING_ACTIVATION) !== ($hash === null)
            || ($row['role_id'] !== null && $row['member_role_id'] !== AccountPolicy::MEMBER_ROLE_ID)
        ) {
            throw new RuntimeException('Invalid stored account identity.');
        }

        $roles = [];
        foreach (['role_id', 'member_role_id'] as $column) {
            if ($row[$column] !== null) {
                $roles[] = RoleId::fromString(StoredRefreshSession::text($row[$column]));
            }
        }

        return new self(
            UserId::fromString(StoredRefreshSession::text($row['id'])),
            $email,
            $state,
            StoredRefreshSession::readInstant($row['created_at']),
            StoredRefreshSession::readInstant($row['updated_at']),
            $hash,
            authenticationVersion: StoredRefreshSession::integer($row['auth_version']),
            authenticationAuthorityRevision: StoredRefreshSession::integer($row['auth_revision']),
            roleIds: $roles,
            authorizationAssignmentRevision: StoredRefreshSession::integer($row['role_revision'])
        );
    }
}
