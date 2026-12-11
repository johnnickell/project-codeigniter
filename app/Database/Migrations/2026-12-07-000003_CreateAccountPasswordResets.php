<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Class CreateAccountPasswordResets
 */
final class CreateAccountPasswordResets extends Migration
{
    /**
     * Adds password-version authority and durable reset generations
     */
    public function up(): void
    {
        if (!$this->forge->addColumn('account_users', ['auth_version' => ['type' => 'BIGINT', 'default' => 1]])) {
            throw new RuntimeException('Could not add password version.');
        }
        $this->forge->addField([
            'generation'  => ['type' => 'BIGINT', 'auto_increment' => true],
            'id'          => ['type' => 'CHAR', 'constraint' => 36],
            'user_id'     => ['type' => 'CHAR', 'constraint' => 36],
            'delivery_id' => ['type' => 'CHAR', 'constraint' => 36],
            'digest'      => ['type' => 'CHAR', 'constraint' => 64],
            'revision'    => ['type' => 'BIGINT'],
            'snapshot'    => ['type' => 'TEXT']
        ]);
        $this->forge->addKey('generation', true);
        $this->forge->addKey(['user_id', 'generation']);
        $this->forge->addUniqueKey('id');
        $this->forge->addUniqueKey('delivery_id');
        $this->forge->addUniqueKey(['user_id', 'digest']);
        $this->forge->addForeignKey('user_id', 'account_users', 'id');
        $options = $this->db->getPlatform() === 'MySQLi' ? ['ENGINE' => 'InnoDB'] : [];
        if (!$this->forge->createTable('account_password_resets', false, $options)) {
            throw new RuntimeException('Could not create account password resets.');
        }
    }

    /**
     * Removes reset storage without downgrading a rotated authentication version
     */
    public function down(): void
    {
        throw new RuntimeException('Password recovery authority cannot be downgraded.');
    }
}
