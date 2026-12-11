<?php

declare(strict_types=1);

namespace App\Persistence;

use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryClaimToken;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryFailure;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\EncryptedCredentialMaterial;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;

/**
 * Class StoredActivationDelivery
 */
final class StoredActivationDelivery extends ActivationDelivery
{
    /**
     * Restores the exact delivery and lease state
     *
     * @phpstan-param array<string, mixed> $snapshot
     */
    public static function restore(
        ActivationDeliveryId $id,
        UserId $user,
        DateTimeImmutable $expires,
        array $snapshot
    ): self {
        return new self(
            $id,
            $user,
            EmailAddress::fromString(StoredRefreshSession::text($snapshot['email'])),
            $snapshot['encrypted'] === null ? null : EncryptedCredentialMaterial::fromString(
                StoredRefreshSession::text($snapshot['encrypted'])
            ),
            $expires,
            StoredRefreshSession::readInstant($snapshot['due']),
            CredentialDeliveryStatus::from(StoredRefreshSession::text($snapshot['status'])),
            $snapshot['claim'] === null ? null : CredentialDeliveryClaimToken::fromString(
                StoredRefreshSession::text($snapshot['claim'])
            ),
            self::optionalInstant($snapshot['claimed']),
            self::optionalInstant($snapshot['lease']),
            StoredRefreshSession::integer($snapshot['attempts']),
            self::optionalInstant($snapshot['attempt']),
            self::optionalInstant($snapshot['outcome']),
            $snapshot['failure'] === null ? null : CredentialDeliveryFailure::from(
                StoredRefreshSession::text($snapshot['failure'])
            )
        );
    }

    /**
     * Reads an optional instant from a stored snapshot
     */
    public static function optionalInstant(mixed $value): ?DateTimeImmutable
    {
        return $value === null ? null : StoredRefreshSession::readInstant($value);
    }
}
