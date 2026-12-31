<?php

declare(strict_types=1);

namespace App\Persistence;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEligibility;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEvidence;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use RuntimeException;

/**
 * Class AccountBootstrapEvidence
 */
final readonly class AccountBootstrapEvidence implements BootstrapEvidenceRepository
{
    /**
     * Constructs AccountBootstrapEvidence
     *
     * @phpstan-param BaseConnection<*, *> $db
     */
    public function __construct(private BaseConnection $db, private AccountUserStore $users)
    {
    }

    /**
     * Verifies the live PostgreSQL target against the checkout's configured database name
     */
    public function assertTarget(string $database): void
    {
        if ($this->db->getPlatform() !== 'Postgre') {
            throw new RuntimeException('Bootstrap requires the PostgreSQL account store.');
        }
        $result = $this->db->query(
            <<<'SQL'
            SELECT current_database()::text = ? AND current_user = pg_get_userbyid(datdba)
                AND current_schema() = 'public'
                AND current_setting('transaction_isolation') = 'read committed' AS eligible
            FROM pg_database WHERE datname = current_database()
            SQL,
            [$database]
        );
        if (!$result instanceof BaseResult || ($result->getRowArray()['eligible'] ?? null) !== 't') {
            throw new RuntimeException('Could not verify the configured account store.');
        }
    }

    /**
     * @inheritDoc
     */
    public function getEligibilityUnderGuard(): BootstrapEligibility
    {
        if ($this->db->transDepth !== 1 || $this->db->getPlatform() !== 'Postgre') {
            return BootstrapEligibility::UNKNOWN;
        }

        // Hold a fence against all competing writes to the evidence, memberships, catalog and grant marker.
        $tables = array_map(
            fn (string $name): string => $this->db->protectIdentifiers($name, true),
            ['account_bootstrap', 'account_policy', 'account_users', 'account_activation_grants']
        );
        if ($this->db->query('LOCK TABLE '.implode(', ', $tables).' IN SHARE ROW EXCLUSIVE MODE') === false) {
            return BootstrapEligibility::UNKNOWN;
        }
        $record = $this->record();
        if ($record === null) {
            return BootstrapEligibility::UNKNOWN;
        }
        if ($record['user_id'] !== null) {
            return BootstrapEligibility::COMMITTED;
        }
        if ($record['delivery_id'] !== null || $record['system_id'] !== null || $record['occurred_at'] !== null) {
            return BootstrapEligibility::UNKNOWN;
        }

        $policy = new AccountPolicy($this->db);
        if ($this->users->hasRoleAssignment($policy->administrator()->getId())) {
            return BootstrapEligibility::OCCUPIED;
        }
        if (
            $policy->reservedAdministrator() !== null
            || $this->db->table('account_activation_grants')->where('bootstrap !=', '0')->countAllResults() > 0
        ) {
            return BootstrapEligibility::PENDING;
        }

        return BootstrapEligibility::ELIGIBLE;
    }

    /**
     * @inheritDoc
     */
    public function add(BootstrapEvidence $evidence): void
    {
        if (
            $this->db->transDepth !== 1
            || !$this->db->table('account_bootstrap')->where('id', 1)->where('user_id', null)->update([
                'system_id'   => $evidence->systemId->toString(),
                'user_id'     => $evidence->userId->toString(),
                'delivery_id' => $evidence->activationDeliveryId->toString(),
                'occurred_at' => StoredRefreshSession::instant($evidence->occurredAt)
            ])
            || $this->db->affectedRows() !== 1
        ) {
            throw new RuntimeException('Could not store permanent bootstrap evidence.');
        }
    }

    /**
     * Reads the permanent record for the retained User ID
     */
    public function originalDelivery(UserId $userId): ?ActivationDeliveryId
    {
        $record = $this->record();
        if (($record['user_id'] ?? null) !== $userId->toString()) {
            return null;
        }

        return ActivationDeliveryId::fromString(StoredRefreshSession::text($record['delivery_id']));
    }

    /**
     * Reads the installation's one evidence record
     *
     * @return array<string, mixed>|null
     */
    private function record(): ?array
    {
        $result = $this->db->table('account_bootstrap')->where('id', 1)->get();
        if (!$result instanceof BaseResult) {
            throw new RuntimeException('Could not read bootstrap evidence.');
        }

        return $result->getRowArray();
    }
}
