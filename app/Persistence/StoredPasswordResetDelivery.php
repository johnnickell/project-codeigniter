<?php

declare(strict_types=1);

namespace App\Persistence;

use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryClaimToken;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryFailure;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\EncryptedCredentialMaterial;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDelivery;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;

/**
 * Class StoredPasswordResetDelivery
 */
final class StoredPasswordResetDelivery extends PasswordResetDelivery
{
    /**
     * Restores the complete sealed delivery state and lease
     *
     * @phpstan-param array<string, mixed> $state
     */
    public static function restore(
        PasswordResetDeliveryId $id,
        UserId $user,
        DateTimeImmutable $expires,
        array $state
    ): self {
        return new self(
            $id,
            $user,
            EmailAddress::fromString(StoredRefreshSession::text($state['email'])),
            $state['encrypted'] === null ? null : EncryptedCredentialMaterial::fromString(
                StoredRefreshSession::text($state['encrypted'])
            ),
            $expires,
            StoredRefreshSession::readInstant($state['due']),
            CredentialDeliveryStatus::from(StoredRefreshSession::text($state['status'])),
            $state['claim'] === null ? null : CredentialDeliveryClaimToken::fromString(
                StoredRefreshSession::text($state['claim'])
            ),
            StoredActivationDelivery::optionalInstant($state['claimed']),
            StoredActivationDelivery::optionalInstant($state['lease']),
            StoredRefreshSession::integer($state['attempts']),
            StoredActivationDelivery::optionalInstant($state['attempt']),
            StoredActivationDelivery::optionalInstant($state['outcome']),
            $state['failure'] === null ? null : CredentialDeliveryFailure::from(
                StoredRefreshSession::text($state['failure'])
            )
        );
    }
}
