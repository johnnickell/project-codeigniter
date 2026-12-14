<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Class RetainActivationGenerations
 */
final class RetainActivationGenerations extends Migration
{
    private const string TABLE = 'account_activation_grants';

    /**
     * Adds support for later generations without discarding the initial grant
     */
    public function up(): void
    {
        $db = $this->nativeConnection();
        $table = $db->prefixTable(self::TABLE);
        $indexPrefix = $db->getPlatform() === 'MySQLi' ? '' : $table.'_';
        $indexes = $db->getIndexData($table);
        if (
            (!$db->fieldExists('generation', self::TABLE)
                && !$this->forge->addColumn(self::TABLE, ['generation' => ['type' => 'BIGINT', 'default' => 1]]))
            || (!isset($indexes[$indexPrefix.'user_id_generation'])
                && !$this->forge->addUniqueKey(['user_id', 'generation'])->processIndexes(self::TABLE))
            || (isset($indexes[$indexPrefix.'user_id'])
                && !$this->forge->dropKey(self::TABLE, $indexPrefix.'user_id', false))
        ) {
            throw new RuntimeException('Could not install activation history support.');
        }
    }

    /**
     * Restores the single-generation schema only when no history would be lost
     */
    public function down(): void
    {
        if ($this->db->table(self::TABLE)->where('generation >', 1)->countAllResults() > 0) {
            throw new RuntimeException('Cannot downgrade while activation history is retained.');
        }
        $db = $this->nativeConnection();
        $indexPrefix = $db->getPlatform() === 'MySQLi' ? '' : $db->prefixTable(self::TABLE).'_';
        if (
            !$this->forge->addUniqueKey('user_id')->processIndexes(self::TABLE)
            || !$this->forge->dropKey(self::TABLE, $indexPrefix.'user_id_generation', false)
            || !$this->forge->dropColumn(self::TABLE, 'generation')
        ) {
            throw new RuntimeException('Could not restore the single-generation activation schema.');
        }
    }

    /**
     * Returns the native connection needed for schema introspection
     *
     * @phpstan-return BaseConnection<*, *>
     */
    private function nativeConnection(): BaseConnection
    {
        if (!$this->db instanceof BaseConnection) {
            throw new RuntimeException('Activation history requires a native database connection.');
        }

        return $this->db;
    }
}
