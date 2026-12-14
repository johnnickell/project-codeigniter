<?php

declare(strict_types=1);

namespace App\Persistence;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\DueCredentialDelivery;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\ExpiredCredentialDelivery;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Domain\Exception\DomainException;
use LogicException;
use RuntimeException;

/**
 * Class AccountActivationStore
 *
 * Persists initial and restoration activation generations; capture stays scoped to the reserved administrator.
 */
final readonly class AccountActivationStore implements ActivationGrantRepository
{
    /**
     * Constructs AccountActivationStore
     *
     * @phpstan-param BaseConnection<*, *> $db
     */
    public function __construct(private BaseConnection $db)
    {
    }

    /**
     * @inheritDoc
     */
    public function findDue(DateTimeImmutable $at, int $limit): array
    {
        $grant = $this->reservedGrant();
        $delivery = $grant?->getDelivery();
        if ($limit < 1 || $grant === null || $delivery === null || !$grant->isUsableAt($at)) {
            return [];
        }
        if (!$delivery->isDueAt($at)) {
            return [];
        }

        return [new DueCredentialDelivery(
            $grant->purpose(),
            $delivery->getId(),
            $grant->getUserId(),
            $delivery->getNextAttemptAt(),
            $grant->getRevision(),
            $delivery->getStatus()
        )];
    }

    /**
     * @inheritDoc
     */
    public function findExpired(DateTimeImmutable $at, int $limit): array
    {
        $grant = $this->reservedGrant();
        $delivery = $grant?->getDelivery();
        if ($limit < 1 || $grant === null || !$grant->isIssued() || $delivery === null) {
            return [];
        }
        if (!$delivery->isExpirableAt($at)) {
            return [];
        }

        return [new ExpiredCredentialDelivery(
            $grant->purpose(),
            $delivery->getId(),
            $grant->getUserId(),
            null,
            $grant->getExpiresAt(),
            $grant->getRevision(),
            $delivery->getStatus()
        )];
    }

    /**
     * @inheritDoc
     */
    public function getById(ActivationGrantId $activationGrantId): ?ActivationGrant
    {
        return $this->read('id', $activationGrantId->toString());
    }

    /**
     * @inheritDoc
     */
    public function getByDeliveryId(ActivationDeliveryId $activationDeliveryId): ?ActivationGrant
    {
        return $this->read('delivery_id', $activationDeliveryId->toString());
    }

    /**
     * @inheritDoc
     */
    public function getLatestByUserId(UserId $userId): ?ActivationGrant
    {
        $row = $this->latestRow($userId);

        return $row === null ? null : StoredActivationGrant::restore($row);
    }

    /**
     * @inheritDoc
     */
    public function add(ActivationGrant $activationGrant): bool
    {
        $this->requireTransaction();
        $userId = $activationGrant->getUserId();
        $delivery = $activationGrant->getDelivery();
        $user = (new AccountUserStore($this->db))->getById($userId);
        $reserved = (new AccountPolicy($this->db))->reservedAdministrator();
        if (
            $reserved === null || !$reserved->equals($userId) || $user === null
            || !$activationGrant->isIssued() || $activationGrant->getRevision() !== 0
            || $activationGrant->getOrigin() !== ActivationOrigin::PRIVATE_INVITATION
            || !$delivery->isPristine() || !$delivery->getUserId()->equals($userId)
            || !$delivery->getEmail()->equals($user->getEmail())
            || $delivery->getExpiresAt() != $activationGrant->getExpiresAt()
            || preg_match('/\A[0-9a-f]{64}\z/', $activationGrant->getCredentialHash()) !== 1
            || $this->getLatestByUserId($userId) !== null
        ) {
            return false;
        }
        if (!$this->db->table('account_activation_grants')->insert(StoredActivationGrant::row($activationGrant))) {
            throw new RuntimeException('Could not insert activation authority.');
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    public function replace(ActivationGrant $predecessor, ActivationGrant $replacement): bool
    {
        $this->requireTransaction();
        $stored = $this->getLatestByUserId($predecessor->getUserId());
        $expected = StoredActivationGrant::row($predecessor);
        $next = StoredActivationGrant::row($replacement);
        if ($stored === null || StoredActivationGrant::row($stored) !== $expected) {
            return false;
        }
        try {
            $transition = $this->transition($stored, $replacement);
        } catch (DomainException) {
            return false;
        }
        if ($transition === null || $transition->getRevision() === $stored->getRevision()) {
            return false;
        }
        if (StoredActivationGrant::row($transition) !== $next) {
            return false;
        }
        $updated = $this->db->table('account_activation_grants')->where([
            'id'       => $expected['id'],
            'revision' => $expected['revision']
        ])->update(['revision' => $next['revision'], 'snapshot' => $next['snapshot']]);
        if (!$updated) {
            throw new RuntimeException('Could not replace activation authority.');
        }

        return $this->db->affectedRows() === 1;
    }

    /**
     * @inheritDoc
     */
    public function replaceWithSuccessor(
        ActivationGrant $predecessor,
        ActivationGrant $terminalPredecessor,
        ActivationGrant $successor
    ): bool {
        throw new LogicException('Invitation administration is not configured.');
    }

    /**
     * @inheritDoc
     */
    public function addSuccessor(ActivationGrant $successor): bool
    {
        $this->requireTransaction();
        $id = $successor->getUserId();
        $user = (new AccountUserStore($this->db))->lockRecoveryUser($id);
        $delivery = $successor->getDelivery();
        $row = $this->latestRow($id);
        $previous = $row === null ? null : StoredActivationGrant::restore($row);
        $openStates = [
            CredentialDeliveryStatus::PENDING,
            CredentialDeliveryStatus::CLAIMED,
            CredentialDeliveryStatus::RETRY_PENDING
        ];
        $openDelivery = in_array($previous?->getDelivery()->getStatus(), $openStates, true);
        if (
            $user?->getState() !== UserState::PENDING_ACTIVATION || $previous?->isIssued() || $openDelivery
            || !$successor->isIssued() || $successor->getRevision() !== 0
            || $successor->getOrigin() !== ActivationOrigin::PRIVATE_INVITATION
            || !$delivery->isPristine() || !$delivery->getUserId()->equals($id)
            || !$delivery->getEmail()->equals($user->getEmail())
            || $delivery->getExpiresAt() != $successor->getExpiresAt()
            || $this->getById($successor->getId()) !== null
            || $this->getByDeliveryId($delivery->getId()) !== null
            || $this->read('digest', $successor->getCredentialHash()) !== null
        ) {
            return false;
        }
        $generation = $row === null ? 1 : StoredRefreshSession::integer($row['generation']) + 1;
        $next = [...StoredActivationGrant::row($successor), 'generation' => $generation];
        if (!$this->db->table('account_activation_grants')->insert($next)) {
            throw new RuntimeException('Could not insert restored activation authority.');
        }

        return true;
    }

    /**
     * Reads the latest activation generation without dropping earlier terminal authority
     *
     * @return array<string, mixed>|null
     */
    private function latestRow(UserId $id): ?array
    {
        $result = $this->db->table('account_activation_grants')->where('user_id', $id->toString())
            ->orderBy('generation', 'DESC')->get(1);
        if (!$result instanceof BaseResult) {
            throw new RuntimeException('Could not read the latest activation generation.');
        }

        return $result->getRowArray();
    }

    /**
     * Checks a supported domain transition against the complete stored predecessor
     */
    private function transition(ActivationGrant $current, ActivationGrant $next): ?ActivationGrant
    {
        if (!$current->isIssued()) {
            return null;
        }
        if (($consumed = $next->getConsumedAt()) !== null) {
            return $current->consume($consumed);
        }
        $delivery = $next->getDelivery();
        $status = $delivery->getStatus();
        $prior = $current->getDelivery();
        $claim = $delivery->getClaimToken();
        $claimed = $delivery->getClaimedAt();
        $lease = $delivery->getLeaseUntil();
        if ($status === CredentialDeliveryStatus::CLAIMED && $claim !== null && $claimed !== null && $lease !== null) {
            return $current->claimDelivery($claim, $claimed, $lease);
        }
        $token = $prior->getClaimToken();
        $outcome = $delivery->getLastOutcomeAt();
        $failure = $delivery->getLastFailure();
        if ($status === CredentialDeliveryStatus::EXPIRED && $outcome == $prior->getLastOutcomeAt()) {
            return $current->expireDeliveryAt($current->getExpiresAt());
        }
        if ($token === null || $outcome === null) {
            return null;
        }

        if (
            $failure !== null
            && in_array($status, [CredentialDeliveryStatus::RETRY_PENDING, CredentialDeliveryStatus::EXPIRED], true)
        ) {
            return $current->failDelivery($token, $outcome, $failure);
        }

        return match ($status) {
            CredentialDeliveryStatus::DELIVERED => $current->confirmDelivery($token, $outcome),
            CredentialDeliveryStatus::PERMANENT_FAILURE => $current->failDeliveryPermanently($token, $outcome),
            default => null
        };
    }

    /**
     * Reads the single grant for the reserved administrator
     */
    private function reservedGrant(): ?ActivationGrant
    {
        $id = (new AccountPolicy($this->db))->reservedAdministrator();

        return $id === null ? null : $this->getLatestByUserId($id);
    }

    /**
     * Reads one grant by its indexed identity
     */
    private function read(string $column, string $id): ?ActivationGrant
    {
        $result = $this->db->table('account_activation_grants')->where($column, $id)->get();
        if (!$result instanceof BaseResult) {
            throw new RuntimeException('Could not read activation authority.');
        }
        $row = $result->getRowArray();

        return $row === null ? null : StoredActivationGrant::restore($row);
    }

    /**
     * Requires one caller-owned transaction for activation writes
     */
    private function requireTransaction(): void
    {
        if ($this->db->transDepth !== 1) {
            throw new LogicException('Activation requires a single owning transaction.');
        }
    }
}
