<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Persistence\AccountBootstrapEvidence;
use CodeIgniter\Boot;
use CodeIgniter\CLI\Console;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\SQLite3\Connection;
use Config\AccountTransport;
use Config\Database;
use Config\Paths;
use Config\Services;

/**
 * Class BootstrapInvitationSpark
 */
final class BootstrapInvitationSpark extends Boot
{
    /**
     * Runs native Spark with an isolated writable and environment directory
     */
    public static function run(): int
    {
        define('FCPATH', dirname(__DIR__, 2).'/public/');
        chdir(FCPATH);
        $paths = new Paths();
        $paths->writableDirectory = $paths->envDirectory = (string) getenv('BOOTSTRAP_TEST_DIRECTORY');

        return self::bootSpark($paths);
    }

    /**
     * Configures disposable account settings before dispatching the actual argv
     */
    protected static function runCommand(Console $console): int
    {
        $settings = config(AccountTransport::class);
        $settings->origin = 'https://account.test';
        $settings->invitationKey = (string) getenv('BOOTSTRAP_TEST_KEY');
        $database = config(Database::class);
        $database->defaultGroup = 'default';
        $database->default = ['DBDriver' => 'SQLite3', 'database' => WRITEPATH.'accounts.sqlite'];

        // Only the PostgreSQL identity probe is simulated; evidence reads still query the fixture database.
        $guard = new class (Database::connect()) extends Connection {
            /** @phpstan-param BaseConnection<mixed, mixed> $sqlite */
            public function __construct(private readonly BaseConnection $sqlite)
            {
                parent::__construct([]);
            }

            public function getPlatform(): string
            {
                return 'Postgre';
            }

            public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
            {
                if (str_contains($sql, 'FROM pg_database WHERE datname = current_database()')) {
                    return $this->sqlite->query(
                        "SELECT 't' AS eligible WHERE ? = ?",
                        [$binds[0], $this->sqlite->database]
                    );
                }

                return $this->sqlite->query($sql, $binds, $setEscapeFlags, $queryClass);
            }

            /** @phpstan-return BaseBuilder<BaseConnection<mixed, mixed>> */
            public function table($tableName): BaseBuilder
            {
                return $this->sqlite->table($tableName);
            }
        };
        Services::injectMock('accountBootstrapEvidence', new AccountBootstrapEvidence($guard));

        return parent::runCommand($console);
    }
}
