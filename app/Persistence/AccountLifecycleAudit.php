<?php

declare(strict_types=1);

namespace App\Persistence;

use CodeIgniter\Database\BaseConnection;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidence;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use RuntimeException;

/**
 * Class AccountLifecycleAudit
 */
final readonly class AccountLifecycleAudit implements AuditEvidenceRepository
{
    /**
     * Constructs AccountLifecycleAudit
     *
     * @phpstan-param BaseConnection<*, *> $db
     */
    public function __construct(private BaseConnection $db)
    {
    }

    /**
     * @inheritDoc
     */
    public function add(AuditEvidence $evidence): void
    {
        if (
            $this->db->transDepth !== 1 || !$this->db->table('account_lifecycle_audit')->insert([
                'id'       => $evidence->getId()->toString(),
                'evidence' => json_encode($evidence->toArray(), JSON_THROW_ON_ERROR)
            ])
        ) {
            throw new RuntimeException('Could not persist account lifecycle evidence.');
        }
    }
}
