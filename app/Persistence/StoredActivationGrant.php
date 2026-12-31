<?php

declare(strict_types=1);

namespace App\Persistence;

use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use RuntimeException;

/**
 * Class StoredActivationGrant
 */
final class StoredActivationGrant extends ActivationGrant
{
    /**
     * Restores the indexed grant and its owned delivery
     *
     * @param array<string, mixed> $row
     */
    public static function restore(array $row): self
    {
        $snapshot = json_decode(StoredRefreshSession::text($row['snapshot']), true, 4, JSON_THROW_ON_ERROR);
        $bootstrap = $row['bootstrap'] ?? null;
        if (!is_array($snapshot) || !in_array($bootstrap, ['0', '1'], true)) {
            throw new RuntimeException('Invalid activation snapshot.');
        }
        $user = UserId::fromString(StoredRefreshSession::text($row['user_id']));
        $expires = StoredRefreshSession::readInstant($snapshot['expires']);
        $deliveryId = ActivationDeliveryId::fromString(StoredRefreshSession::text($row['delivery_id']));

        return new self(
            ActivationOrigin::from(StoredRefreshSession::text($snapshot['origin'])),
            ActivationGrantId::fromString(StoredRefreshSession::text($row['id'])),
            $user,
            StoredRefreshSession::text($row['digest']),
            $expires,
            StoredActivationDelivery::restore($deliveryId, $user, $expires, $snapshot),
            StoredActivationDelivery::optionalInstant($snapshot['consumed']),
            StoredActivationDelivery::optionalInstant($snapshot['revoked']),
            StoredRefreshSession::integer($row['revision']),
            bootstrap: $bootstrap === '1'
        );
    }

    /**
     * Projects the complete durable grant and delivery state
     *
     * @return array{id: string, user_id: string, delivery_id: string, digest: string, revision: int,
     *     bootstrap: string, snapshot: string}
     */
    public static function row(ActivationGrant $grant): array
    {
        $delivery = $grant->getDelivery();
        $instant = static fn (?DateTimeImmutable $at): ?string => self::optionalString($at);

        return [
            'id'          => $grant->getId()->toString(),
            'user_id'     => $grant->getUserId()->toString(),
            'delivery_id' => $delivery->getId()->toString(),
            'digest'      => $grant->getCredentialHash(),
            'revision'    => $grant->getRevision(),
            'bootstrap'   => $grant->isBootstrap() ? '1' : '0',
            'snapshot'    => json_encode([
                'origin'    => $grant->getOrigin()->value,
                'expires'   => $instant($grant->getExpiresAt()),
                'consumed'  => $instant($grant->getConsumedAt()),
                'revoked'   => $instant($grant->getRevokedAt()),
                'email'     => $delivery->getEmail()->toString(),
                'encrypted' => $delivery->getEncryptedMaterial()?->reveal(),
                'due'       => $instant($delivery->getDueAt()),
                'status'    => $delivery->getStatus()->value,
                'claim'     => $delivery->getClaimToken()?->toString(),
                'claimed'   => $instant($delivery->getClaimedAt()),
                'lease'     => $instant($delivery->getLeaseUntil()),
                'attempts'  => $delivery->getAttemptCount(),
                'attempt'   => $instant($delivery->getLastAttemptAt()),
                'outcome'   => $instant($delivery->getLastOutcomeAt()),
                'failure'   => $delivery->getLastFailure()?->value
            ], JSON_THROW_ON_ERROR)
        ];
    }

    /**
     * Formats a stored optional instant
     */
    private static function optionalString(?DateTimeImmutable $at): ?string
    {
        return $at === null ? null : StoredRefreshSession::instant($at);
    }
}
