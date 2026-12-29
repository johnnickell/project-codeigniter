<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\BaseResult;
use Config\Services;
use RuntimeException;
use Throwable;

/**
 * Class MigrateFreshAccounts
 */
final class MigrateFreshAccounts extends BaseCommand
{
    protected $group = 'Accounts';
    protected $name = 'account:migrate-fresh';
    protected $description = 'Installs the account schema into an empty PostgreSQL database.';
    protected $usage = 'account:migrate-fresh <expected-database>';

    /**
     * Checks the target and installs the schema and migration history atomically
     */
    public function run(array $params): int
    {
        $expectedDatabase = $params[0] ?? null;
        if (count($params) !== 1 || !is_string($expectedDatabase) || $expectedDatabase === '') {
            CLI::error('Supply the expected fresh PostgreSQL database name.');

            return EXIT_ERROR;
        }

        try {
            $db = db_connect();
            if ($db->getPlatform() !== 'Postgre') {
                throw new RuntimeException('The default connection is not PostgreSQL.');
            }
            Services::fightTransactionalUnitOfWork()->commitTransactional(
                static function () use ($db, $expectedDatabase): void {
                    $lock = $db->query(
                        "SELECT pg_try_advisory_xact_lock(hashtext('codeigniter.account.migrate-fresh')) AS held"
                    );
                    if (!$lock instanceof BaseResult || ($lock->getRowArray()['held'] ?? null) !== 't') {
                        throw new RuntimeException('Another fresh migration holds the database lock.');
                    }
                    $result = $db->query(
                        <<<'SQL'
                        SELECT current_database() = ? AND current_user = pg_get_userbyid(datdba)
                            AND current_schema() = 'public'
                            AND current_setting('transaction_isolation') = 'read committed'
                            AND NOT EXISTS (
                                SELECT 1 FROM pg_namespace
                                WHERE nspname NOT IN ('public', 'information_schema') AND left(nspname, 3) <> 'pg_'
                            )
                            AND NOT EXISTS (
                                SELECT 1 FROM pg_depend WHERE refclassid = 'pg_namespace'::regclass
                                    AND refobjid = 'public'::regnamespace
                            ) AS eligible
                        FROM pg_database WHERE datname = current_database()
                        SQL,
                        [$expectedDatabase]
                    );
                    if (!$result instanceof BaseResult || ($result->getRowArray()['eligible'] ?? null) !== 't') {
                        throw new RuntimeException('The configured database is not an eligible fresh target.');
                    }
                    if (!Services::migrations(null, $db, false)->setNamespace(null)->latest()) {
                        throw new RuntimeException('The migration runner did not complete.');
                    }
                }
            );
        } catch (Throwable) {
            CLI::error('Fresh migration could not be confirmed. Check the private PostgreSQL target and schema.');

            return EXIT_ERROR;
        }

        CLI::write('Fresh PostgreSQL account schema and migration history installed.');

        return EXIT_SUCCESS;
    }
}
