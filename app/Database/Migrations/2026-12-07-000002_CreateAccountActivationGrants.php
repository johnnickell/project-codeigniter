<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Class CreateAccountActivationGrants
 */
final class CreateAccountActivationGrants extends Migration
{
    /**
     * Creates activation authority and encrypted delivery storage
     */
    public function up(): void
    {
        $attributes = $this->db->getPlatform() === 'MySQLi' ? ['ENGINE' => 'InnoDB'] : [];
        $this->forge->addField([
            'id'          => ['type' => 'CHAR', 'constraint' => 36],
            'user_id'     => ['type' => 'CHAR', 'constraint' => 36],
            'delivery_id' => ['type' => 'CHAR', 'constraint' => 36],
            'digest'      => ['type' => 'CHAR', 'constraint' => 64],
            'revision'    => ['type' => 'BIGINT'],
            'snapshot'    => ['type' => 'TEXT']
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('user_id');
        $this->forge->addUniqueKey('delivery_id');
        $this->forge->addUniqueKey('digest');
        $this->forge->addForeignKey('user_id', 'account_users', 'id');
        if (!$this->forge->createTable('account_activation_grants', false, $attributes)) {
            throw new RuntimeException('Could not create account activation grants.');
        }
    }

    /**
     * Removes the account activation grant table
     */
    public function down(): void
    {
        if (!$this->forge->dropTable('account_activation_grants')) {
            throw new RuntimeException('Could not drop account activation grants.');
        }
    }
}
