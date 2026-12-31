<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Persistence\AccountPolicy;
use CodeIgniter\Database\Migration;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use RuntimeException;

/**
 * Class CreateAccountUsers
 */
final class CreateAccountUsers extends Migration
{
    /**
     * Creates identity rows with an exact canonical email claim and an authority revision
     */
    public function up(): void
    {
        $attributes = $this->db->getPlatform() === 'MySQLi' ? ['ENGINE' => 'InnoDB'] : [];
        $this->forge->addField([
            'id'            => ['type' => 'CHAR', 'constraint' => 36],
            'role_revision' => ['type' => 'VARCHAR', 'constraint' => 64],
            'created_at'    => ['type' => 'CHAR', 'constraint' => 27],
            'reserved_user' => ['type' => 'CHAR', 'constraint' => 36, 'null' => true]
        ]);
        $this->forge->addKey('id', true);
        if (
            !$this->forge->createTable('account_policy', false, $attributes)
            || !$this->db->table('account_policy')->insert([
                'id'            => AccountPolicy::ROLE_ID,
                'role_revision' => RoleRevision::initial()->toString(),
                'created_at'    => '2026-12-07T00:00:00.000000Z'
            ])
        ) {
            throw new RuntimeException('Could not install initial account policy.');
        }

        $this->forge->addField([
            'id'             => ['type' => 'CHAR', 'constraint' => 36],
            'email'          => ['type' => 'VARCHAR', 'constraint' => 254],
            'email_digest'   => ['type' => 'CHAR', 'constraint' => 64],
            'state'          => ['type' => 'VARCHAR', 'constraint' => 32],
            'created_at'     => ['type' => 'CHAR', 'constraint' => 27],
            'updated_at'     => ['type' => 'CHAR', 'constraint' => 27],
            'password_hash'  => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'auth_revision'  => ['type' => 'BIGINT'],
            'role_id'        => ['type' => 'CHAR', 'constraint' => 36, 'null' => true],
            'member_role_id' => ['type' => 'CHAR', 'constraint' => 36, 'null' => true],
            'role_revision'  => ['type' => 'BIGINT']
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('email_digest');
        $this->forge->addUniqueKey('role_id');
        $this->forge->addForeignKey('role_id', 'account_policy', 'id');
        $this->forge->addForeignKey('member_role_id', 'account_policy', 'id');
        if (!$this->forge->createTable('account_users', false, $attributes)) {
            throw new RuntimeException('Could not create account users.');
        }
    }

    /**
     * Removes the account user table
     */
    public function down(): void
    {
        if (!$this->forge->dropTable('account_users') || !$this->forge->dropTable('account_policy')) {
            throw new RuntimeException('Could not drop account users.');
        }
    }
}
