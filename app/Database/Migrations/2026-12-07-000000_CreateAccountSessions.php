<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Class CreateAccountSessions
 */
final class CreateAccountSessions extends Migration
{
    /**
     * Creates session rows and the unique current and historical digest index
     */
    public function up(): void
    {
        $attributes = $this->db->getPlatform() === 'MySQLi' ? ['ENGINE' => 'InnoDB'] : [];
        $this->forge->addField([
            'id'                     => ['type' => 'CHAR', 'constraint' => 36],
            'user_id'                => ['type' => 'CHAR', 'constraint' => 36],
            'created_at'             => ['type' => 'CHAR', 'constraint' => 27],
            'last_activity_at'       => ['type' => 'CHAR', 'constraint' => 27],
            'idle_expires_at'        => ['type' => 'CHAR', 'constraint' => 27],
            'absolute_expires_at'    => ['type' => 'CHAR', 'constraint' => 27],
            'authentication_version' => ['type' => 'BIGINT'],
            'remembered'             => ['type' => 'SMALLINT'],
            'revision'               => ['type' => 'BIGINT'],
            'revoked'                => ['type' => 'SMALLINT'],
            'credential_position'    => ['type' => 'BIGINT']
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'revoked', 'idle_expires_at']);
        if (!$this->forge->createTable('account_sessions', false, $attributes)) {
            throw new RuntimeException('Could not create account sessions.');
        }

        $this->forge->addField([
            'digest'     => ['type' => 'CHAR', 'constraint' => 64],
            'session_id' => ['type' => 'CHAR', 'constraint' => 36],
            'position'   => ['type' => 'BIGINT']
        ]);
        $this->forge->addKey('digest', true);
        $this->forge->addUniqueKey(['session_id', 'position']);
        $this->forge->addForeignKey('session_id', 'account_sessions', 'id', '', 'CASCADE');
        if (!$this->forge->createTable('account_session_digests', false, $attributes)) {
            throw new RuntimeException('Could not create account session digests.');
        }
    }

    /**
     * Removes the digest index before its owning sessions
     */
    public function down(): void
    {
        if (!$this->forge->dropTable('account_session_digests') || !$this->forge->dropTable('account_sessions')) {
            throw new RuntimeException('Could not drop account sessions.');
        }
    }
}
