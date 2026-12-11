<?php

declare(strict_types=1);

namespace App\Persistence;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\DueCredentialDelivery;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\ExpiredCredentialDelivery;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrant;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Exception\DomainException;
use RuntimeException;

/**
 * Class AccountPasswordResetStore
 */
final readonly class AccountPasswordResetStore implements PasswordResetGrantRepository
{
    private const string TABLE = 'account_password_resets';

    /**
     * Constructs AccountPasswordResetStore
     *
     * @phpstan-param BaseConnection<*, *> $db
     */
    public function __construct(private BaseConnection $db, private AccountUserStore $users)
    {
    }

    /**
     * @inheritDoc
     */
    public function findDue(DateTimeImmutable $at, int $limit): array
    {
        $due = [];
        foreach ($this->latestIssued() as $grant) {
            $delivery = $grant->getDelivery();
            $user = $this->users->getById($grant->getUserId());
            if (
                $user === null || !$grant->isAuthorizedBy($user) || !$grant->isUsableAt($at)
                || !$delivery->isDueAt($at)
            ) {
                continue;
            }
            $due[] = new DueCredentialDelivery(
                $grant->purpose(),
                $delivery->getId(),
                $grant->getUserId(),
                $delivery->getNextAttemptAt(),
                $grant->getRevision(),
                $delivery->getStatus()
            );
        }
        usort($due, static fn (DueCredentialDelivery $a, DueCredentialDelivery $b): int =>
            [$a->getDueAt(), $a->getDeliveryId()->toString()] <=> [$b->getDueAt(), $b->getDeliveryId()->toString()]);

        return array_slice($due, 0, max(0, $limit));
    }

    /**
     * @inheritDoc
     */
    public function findExpired(DateTimeImmutable $at, int $limit): array
    {
        $expired = [];
        foreach ($this->latestIssued() as $grant) {
            $delivery = $grant->getDelivery();
            if ($grant->getExpiresAt() <= $at && $delivery->hasRecoverableMaterial()) {
                $expired[] = new ExpiredCredentialDelivery(
                    $grant->purpose(),
                    $delivery->getId(),
                    $grant->getUserId(),
                    null,
                    $grant->getExpiresAt(),
                    $grant->getRevision(),
                    $delivery->getStatus()
                );
            }
        }
        usort($expired, static function (ExpiredCredentialDelivery $a, ExpiredCredentialDelivery $b): int {
            $time = $a->getExpiresAt() <=> $b->getExpiresAt();

            return $time !== 0 ? $time : $a->getDeliveryId()->toString() <=> $b->getDeliveryId()->toString();
        });

        return array_slice($expired, 0, max(0, min(100, $limit)));
    }

    /**
     * @inheritDoc
     */
    public function getById(PasswordResetGrantId $passwordResetGrantId): ?PasswordResetGrant
    {
        return $this->read('id', $passwordResetGrantId->toString());
    }

    /**
     * @inheritDoc
     */
    public function getByDeliveryId(PasswordResetDeliveryId $passwordResetDeliveryId): ?PasswordResetGrant
    {
        return $this->read('delivery_id', $passwordResetDeliveryId->toString());
    }

    /**
     * @inheritDoc
     */
    public function getLatestByUserId(UserId $userId): ?PasswordResetGrant
    {
        return $this->read('user_id', $userId->toString());
    }

    /**
     * @inheritDoc
     */
    public function add(PasswordResetGrant $passwordResetGrant): bool
    {
        return $this->canInsert($passwordResetGrant)
            && $this->getLatestByUserId($passwordResetGrant->getUserId()) === null
            && $this->insert($passwordResetGrant);
    }

    /**
     * @inheritDoc
     */
    public function appendAfterTerminal(PasswordResetGrant $terminalPredecessor, PasswordResetGrant $successor): bool
    {
        return !$terminalPredecessor->isIssued() && !$terminalPredecessor->getDelivery()->hasRecoverableMaterial()
            && $terminalPredecessor->getUserId()->equals($successor->getUserId())
            && $this->canInsert($successor) && $this->matchesLatest($terminalPredecessor)
            && $this->insert($successor);
    }

    /**
     * @inheritDoc
     */
    public function replace(PasswordResetGrant $predecessor, PasswordResetGrant $replacement): bool
    {
        $user = $this->users->lockRecoveryUser($predecessor->getUserId());
        $delivery = $replacement->getDelivery();
        $cleanup = $replacement->isRevoked() || $delivery->getStatus() === CredentialDeliveryStatus::INVALIDATED
            || ($delivery->getStatus() === CredentialDeliveryStatus::EXPIRED
                && $delivery->getLastOutcomeAt() == $predecessor->getDelivery()->getLastOutcomeAt());
        if (
            $user === null || !$this->matchesLatest($predecessor)
            || (!$predecessor->isAuthorizedBy($user) && (!$cleanup || $replacement->isConsumed()))
        ) {
            return false;
        }
        try {
            $expected = $this->transition($predecessor, $replacement);
        } catch (DomainException) {
            return false;
        }
        $row = StoredPasswordResetGrant::row($replacement);
        if (
            $expected === null || $expected->getRevision() !== $predecessor->getRevision() + 1
            || StoredPasswordResetGrant::row($expected) !== $row
        ) {
            return false;
        }
        if (
            !$this->db->table(self::TABLE)->where('id', $row['id'])->where('revision', $predecessor->getRevision())
            ->update(['revision' => $row['revision'], 'snapshot' => $row['snapshot']])
        ) {
            throw new RuntimeException('Could not replace password reset authority.');
        }

        return $this->db->affectedRows() === 1;
    }

    /**
     * @inheritDoc
     */
    public function replaceWithSuccessor(
        PasswordResetGrant $predecessor,
        PasswordResetGrant $terminalPredecessor,
        PasswordResetGrant $successor
    ): bool {
        return !$terminalPredecessor->isIssued() && !$terminalPredecessor->getDelivery()->hasRecoverableMaterial()
            && $predecessor->getUserId()->equals($successor->getUserId()) && $this->canInsert($successor)
            && $this->replace($predecessor, $terminalPredecessor) && $this->insert($successor);
    }

    /**
     * Checks issuance authority and generation freshness under the User fence
     */
    private function canInsert(PasswordResetGrant $grant): bool
    {
        $user = $this->users->lockRecoveryUser($grant->getUserId());
        $delivery = $grant->getDelivery();

        return $user !== null && $grant->isAuthorizedBy($user) && $grant->isIssued() && $grant->getRevision() === 0
            && $delivery->isPristine() && $delivery->hasRecoverableMaterial()
            && $user->getEmail()->equals($delivery->getEmail()) && $delivery->getUserId()->equals($user->getId())
            && $delivery->getExpiresAt() == $grant->getExpiresAt()
            && $this->getById($grant->getId()) === null && $this->getByDeliveryId($delivery->getId()) === null
            && $this->db->table(self::TABLE)->where('user_id', $user->getId()->toString())
                ->where('digest', $grant->getCredentialHash())->countAllResults() === 0;
    }

    /**
     * Inserts a checked generation or fails the enclosing transaction
     */
    private function insert(PasswordResetGrant $grant): bool
    {
        if (!$this->db->table(self::TABLE)->insert(StoredPasswordResetGrant::row($grant))) {
            throw new RuntimeException('Could not insert password reset authority.');
        }

        return true;
    }

    /**
     * Checks every security-relevant field against the fenced latest generation
     */
    private function matchesLatest(PasswordResetGrant $grant): bool
    {
        $latest = $this->getLatestByUserId($grant->getUserId());

        return $latest !== null && StoredPasswordResetGrant::row($latest) === StoredPasswordResetGrant::row($grant);
    }

    /**
     * Builds a requested write using only the released aggregate transitions
     */
    private function transition(PasswordResetGrant $prior, PasswordResetGrant $next): ?PasswordResetGrant
    {
        if ($prior->isIssued() && ($at = $next->getConsumedAt()) !== null) {
            return $prior->consume($at);
        }
        if ($prior->isIssued() && ($at = $next->getRevokedAt()) !== null) {
            return $prior->revoke($at);
        }
        $old = $prior->getDelivery();
        $delivery = $next->getDelivery();
        $status = $delivery->getStatus();
        if ($status === CredentialDeliveryStatus::INVALIDATED) {
            return $prior->invalidateDelivery();
        }
        if (!$prior->isIssued()) {
            return null;
        }
        $token = $delivery->getClaimToken();
        $claimed = $delivery->getClaimedAt();
        $lease = $delivery->getLeaseUntil();
        if ($status === CredentialDeliveryStatus::CLAIMED && $token !== null && $claimed !== null && $lease !== null) {
            return $prior->claimDelivery($token, $claimed, $lease);
        }
        $token = $old->getClaimToken();
        $outcome = $delivery->getLastOutcomeAt();
        $failure = $delivery->getLastFailure();
        if ($status === CredentialDeliveryStatus::EXPIRED && $outcome == $old->getLastOutcomeAt()) {
            return $prior->expireDeliveryAt($prior->getExpiresAt());
        }
        if ($status === CredentialDeliveryStatus::PENDING) {
            return $prior->requestDeliveryRetry();
        }
        if ($token === null || $outcome === null) {
            return null;
        }
        if (
            $failure !== null && in_array($status, [CredentialDeliveryStatus::RETRY_PENDING,
            CredentialDeliveryStatus::EXPIRED], true)
        ) {
            return $prior->failDelivery($token, $outcome, $failure);
        }

        return match ($status) {
            CredentialDeliveryStatus::DELIVERED => $prior->confirmDelivery($token, $outcome),
            CredentialDeliveryStatus::PERMANENT_FAILURE => $prior->failDeliveryPermanently($token, $outcome),
            default => null
        };
    }

    /**
     * Reads by indexed identity and defaults to the latest generation
     */
    private function read(string $column, string $id): ?PasswordResetGrant
    {
        $rows = $this->db->table(self::TABLE)->where($column, $id)->orderBy('generation', 'DESC')->get(1);
        if (!$rows instanceof BaseResult) {
            throw new RuntimeException('Could not read password reset authority.');
        }
        $row = $rows->getRowArray();

        return $row === null ? null : StoredPasswordResetGrant::restore($row);
    }

    /**
     * Reads only the latest grants in this local account slice, not historical generations
     *
     * @return iterable<PasswordResetGrant>
     */
    private function latestIssued(): iterable
    {
        $groups = $this->db->table(self::TABLE)->selectMax('generation')->groupBy('user_id');
        $rows = $this->db->table(self::TABLE)->whereIn('generation', $groups)->get();
        if (!$rows instanceof BaseResult) {
            throw new RuntimeException('Could not read password reset delivery work.');
        }
        foreach ($rows->getResultArray() as $row) {
            $grant = StoredPasswordResetGrant::restore($row);
            if ($grant->isIssued()) {
                yield $grant;
            }
        }
    }
}
