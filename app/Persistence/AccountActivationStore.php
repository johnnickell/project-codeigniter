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
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Domain\Exception\DomainException;
use LogicException;
use RuntimeException;

/**
 * Class AccountActivationStore
 *
 * Persists initial and restoration activation generations and durable delivery.
 */
final readonly class AccountActivationStore implements ActivationGrantRepository
{
    /**
     * Constructs AccountActivationStore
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
        if ($limit < 1) {
            return [];
        }
        $due = [];
        foreach ($this->latestGrants() as $grant) {
            $delivery = $grant->getDelivery();
            if ($grant->isUsableAt($at) && $delivery->isDueAt($at)) {
                $due[] = new DueCredentialDelivery(
                    $grant->purpose(),
                    $delivery->getId(),
                    $grant->getUserId(),
                    $delivery->getNextAttemptAt(),
                    $grant->getRevision(),
                    $delivery->getStatus()
                );
            }
        }
        usort($due, static fn (DueCredentialDelivery $a, DueCredentialDelivery $b): int =>
            [$a->getDueAt(), $a->getDeliveryId()->toString()] <=> [$b->getDueAt(), $b->getDeliveryId()->toString()]);

        return array_slice($due, 0, $limit);
    }

    /**
     * @inheritDoc
     */
    public function findExpired(DateTimeImmutable $at, int $limit): array
    {
        if ($limit < 1) {
            return [];
        }
        $expired = [];
        foreach ($this->latestGrants() as $grant) {
            $delivery = $grant->getDelivery();
            if ($grant->isIssued() && $delivery->isExpirableAt($at)) {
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

        return array_slice($expired, 0, min(100, $limit));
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
        $user = $this->users->lockRecoveryUser($userId);
        $reserved = (new AccountPolicy($this->db))->reservedAdministrator()?->equals($userId) ?? false;
        if (
            $activationGrant->isBootstrap() !== $reserved || $user?->getState() !== UserState::PENDING_ACTIVATION
            || !$activationGrant->isIssued()
            || $activationGrant->getRevision() !== 0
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
        $id = $predecessor->getUserId();
        if ($this->users->lockRecoveryUser($id) === null) {
            return false;
        }
        $stored = $this->getLatestByUserId($id);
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
        $this->requireTransaction();
        if ($this->db->getPlatform() !== 'Postgre' || !$predecessor->isBootstrap() || !$successor->isBootstrap()) {
            return false;
        }

        $id = $predecessor->getUserId();
        $user = $this->users->lockRecoveryUser($id);
        if ($user?->getState() !== UserState::PENDING_ACTIVATION || !$successor->getUserId()->equals($id)) {
            return false;
        }

        $table = $this->db->protectIdentifiers('account_activation_grants', true);
        $expected = StoredActivationGrant::row($predecessor);
        $lock = $this->db->query("SELECT id FROM $table WHERE id = ? FOR UPDATE", [$expected['id']]);
        if (!$lock instanceof BaseResult || $lock->getRowArray() === null) {
            return false;
        }
        $row = $this->latestRow($id);
        $stored = $row === null ? null : StoredActivationGrant::restore($row);
        $revokedAt = $terminalPredecessor->getRevokedAt();
        $terminal = StoredActivationGrant::row($terminalPredecessor);
        if (
            $row === null || $stored === null || StoredActivationGrant::row($stored) !== $expected
            || $revokedAt === null || !$stored->canResendAt($revokedAt)
            || !$this->validSuccessor($successor, $user)
            || StoredActivationGrant::row($stored->revoke($revokedAt)) !== $terminal
        ) {
            return false;
        }

        // clock_timestamp() is evaluated after both row fences and cannot reuse the handler's earlier time.
        $updated = $this->db->query(
            <<<SQL
            UPDATE $table SET revision = ?, snapshot = ?
            WHERE id = ? AND revision = ? AND clock_timestamp() < CAST(? AS timestamptz)
            SQL,
            [
                $terminal['revision'],
                $terminal['snapshot'],
                $expected['id'],
                $expected['revision'],
                StoredRefreshSession::instant($stored->getExpiresAt())
            ]
        );
        if (!$updated || $this->db->affectedRows() !== 1) {
            return false;
        }

        $this->insertGeneration($successor, StoredRefreshSession::integer($row['generation']) + 1);

        return true;
    }

    /**
     * @inheritDoc
     */
    public function addSuccessor(ActivationGrant $successor): bool
    {
        $this->requireTransaction();
        $id = $successor->getUserId();
        $user = $this->users->lockRecoveryUser($id);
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
            || $successor->isBootstrap() || !$this->validSuccessor($successor, $user)
        ) {
            return false;
        }
        $this->insertGeneration($successor, $row === null ? 1 : StoredRefreshSession::integer($row['generation']) + 1);

        return true;
    }

    /**
     * Checks a pristine successor and its unique identities under the User fence
     */
    private function validSuccessor(ActivationGrant $successor, User $user): bool
    {
        $delivery = $successor->getDelivery();

        return $successor->isIssued() && $successor->getRevision() === 0
            && $successor->getOrigin() === ActivationOrigin::PRIVATE_INVITATION
            && $delivery->isPristine() && $delivery->getUserId()->equals($user->getId())
            && $delivery->getEmail()->equals($user->getEmail())
            && $delivery->getExpiresAt() == $successor->getExpiresAt()
            && $this->getById($successor->getId()) === null
            && $this->getByDeliveryId($delivery->getId()) === null
            && $this->read('digest', $successor->getCredentialHash()) === null;
    }

    /**
     * Inserts the next generation after all preconditions pass
     */
    private function insertGeneration(ActivationGrant $successor, int $generation): void
    {
        $next = [...StoredActivationGrant::row($successor), 'generation' => $generation];
        if (!$this->db->table('account_activation_grants')->insert($next)) {
            throw new RuntimeException('Could not insert the next activation authority.');
        }
    }

    /**
     * Streams the latest generation per User without accumulating grant snapshots
     *
     * @return iterable<ActivationGrant>
     */
    private function latestGrants(): iterable
    {
        $table = $this->db->protectIdentifiers('account_activation_grants', true);
        $result = $this->db->query(
            <<<SQL
            SELECT g.* FROM $table g WHERE NOT EXISTS (
                SELECT 1 FROM $table n WHERE n.user_id = g.user_id AND n.generation > g.generation
            )
            SQL
        );
        if (!$result instanceof BaseResult) {
            throw new RuntimeException('Could not read latest activation generations.');
        }
        try {
            while (is_array($row = $result->getUnbufferedRow('array'))) {
                yield StoredActivationGrant::restore($row);
            }
        } finally {
            $result->freeResult();
        }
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
        if ($current->isBootstrap() && $status === CredentialDeliveryStatus::PENDING) {
            return $current->requestDeliveryRetry();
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
