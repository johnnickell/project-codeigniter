<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Class CreateAccountLifecycleAudit
 */
final class CreateAccountLifecycleAudit extends Migration
{
    /**
     * Creates restricted lifecycle evidence storage on the same transactional engine as Users
     */
    public function up(): void
    {
        $attributes = $this->db->getPlatform() === 'MySQLi' ? ['ENGINE' => 'InnoDB'] : [];
        $this->forge->addField([
            'id'       => ['type' => 'CHAR', 'constraint' => 36],
            'evidence' => ['type' => 'TEXT']
        ]);
        $this->forge->addKey('id', true);
        if (!$this->forge->createTable('account_lifecycle_audit', false, $attributes)) {
            throw new RuntimeException('Could not create account lifecycle evidence storage.');
        }
    }

    /**
     * Removes account lifecycle evidence storage
     */
    public function down(): void
    {
        if (!$this->forge->dropTable('account_lifecycle_audit')) {
            throw new RuntimeException('Could not remove account lifecycle evidence storage.');
        }
    }
}
