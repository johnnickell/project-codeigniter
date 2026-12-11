<?php

declare(strict_types=1);

namespace App\Persistence;

use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrant;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantId;
use Fight\AccessControl\Domain\AccessControl\User\RecoveryAuthority;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use RuntimeException;

/**
 * Class StoredPasswordResetGrant
 */
final class StoredPasswordResetGrant extends PasswordResetGrant
{
    /**
     * Restores the sealed grant, bound authority and owned delivery
     *
     * @param array<string, mixed> $row
     */
    public static function restore(array $row): self
    {
        $state = json_decode(StoredRefreshSession::text($row['snapshot']), true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($state)) {
            throw new RuntimeException('Invalid password reset snapshot.');
        }
        $user = UserId::fromString(StoredRefreshSession::text($row['user_id']));
        $expires = StoredRefreshSession::readInstant($state['expires']);
        $delivery = PasswordResetDeliveryId::fromString(StoredRefreshSession::text($row['delivery_id']));

        return new self(
            PasswordResetGrantId::fromString(StoredRefreshSession::text($row['id'])),
            $user,
            StoredRefreshSession::text($row['digest']),
            $expires,
            StoredPasswordResetDelivery::restore($delivery, $user, $expires, $state),
            new RecoveryAuthority(
                StoredRefreshSession::integer($state['auth_version']),
                StoredRefreshSession::integer($state['email_revision'])
            ),
            StoredActivationDelivery::optionalInstant($state['consumed']),
            StoredActivationDelivery::optionalInstant($state['revoked']),
            StoredRefreshSession::integer($row['revision'])
        );
    }

    /**
     * Encodes the exact durable grant and delivery state
     *
     * @return array{id: string, user_id: string, delivery_id: string, digest: string, revision: int, snapshot: string}
     */
    public static function row(PasswordResetGrant $grant): array
    {
        $delivery = $grant->getDelivery();
        $instant = static function (?DateTimeImmutable $at): ?string {
            return $at === null ? null : StoredRefreshSession::instant($at);
        };

        return [
            'id'          => $grant->getId()->toString(),
            'user_id'     => $grant->getUserId()->toString(),
            'delivery_id' => $delivery->getId()->toString(),
            'digest'      => $grant->getCredentialHash(),
            'revision'    => $grant->getRevision(),
            'snapshot'    => json_encode([
                'auth_version'   => $grant->getAuthority()->getAuthenticationVersion(),
                'email_revision' => $grant->getAuthority()->getCanonicalEmailRevision(),
                'expires'        => $instant($grant->getExpiresAt()),
                'consumed'       => $instant($grant->getConsumedAt()),
                'revoked'        => $instant($grant->getRevokedAt()),
                'email'          => $delivery->getEmail()->toString(),
                'encrypted'      => $delivery->getEncryptedMaterial()?->reveal(),
                'due'            => $instant($delivery->getDueAt()),
                'status'         => $delivery->getStatus()->value,
                'claim'          => $delivery->getClaimToken()?->toString(),
                'claimed'        => $instant($delivery->getClaimedAt()),
                'lease'          => $instant($delivery->getLeaseUntil()),
                'attempts'       => $delivery->getAttemptCount(),
                'attempt'        => $instant($delivery->getLastAttemptAt()),
                'outcome'        => $instant($delivery->getLastOutcomeAt()),
                'failure'        => $delivery->getLastFailure()?->value
            ], JSON_THROW_ON_ERROR)
        ];
    }
}
