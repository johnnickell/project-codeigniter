<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\AccountTransport;
use Config\Services;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use Throwable;

/**
 * Class BootstrapAdministrator
 */
final class BootstrapAdministrator extends BaseCommand
{
    protected $group = 'Accounts';
    protected $name = 'access:bootstrap:admin';
    protected $description = 'Prepares one pending first Super Admin on the named fresh account store.';
    protected $usage = 'access:bootstrap:admin <expected-database> --confirm';
    protected $options = ['--confirm' => 'Confirm the configured first Super Admin.'];

    /**
     * Validates local operator intent and retains the attempt ID before dispatch
     */
    public function run(array $params): int
    {
        $database = $params[0] ?? null;
        if (
            PHP_SAPI !== 'cli' || ENVIRONMENT !== 'development' || !is_string($database) || $database === ''
            || count($params) !== 2 || !array_key_exists('confirm', $params) || $params['confirm'] !== null
        ) {
            CLI::error('Run local bootstrap with the expected database name and --confirm.');

            return EXIT_ERROR;
        }

        try {
            $configuredEmail = trim(config(AccountTransport::class)->bootstrapEmail);
            $email = EmailAddress::fromString(EmailAddress::fromString($configuredEmail)->canonical());
            Services::accountBootstrapEvidence($database);
            $bus = Services::accountBootstrapBus();
            $actor = Services::accountBootstrapActor();
        } catch (Throwable) {
            CLI::error('Bootstrap configuration is unavailable. Check the local account settings and database.');

            return EXIT_ERROR;
        }

        $userId = UserId::generate();
        CLI::write('Bootstrap User ID: '.$userId->toString());
        try {
            $bus->execute(new BootstrapSuperAdmin($actor, $userId, $email));
        } catch (StateConflict) {
            CLI::error('Super Admin bootstrap refused. Check installation eligibility and the managed catalog.');

            return EXIT_ERROR;
        } catch (Throwable) {
            CLI::error('Bootstrap could not confirm its outcome. Inspect this User ID before retrying.');

            return EXIT_ERROR;
        }

        CLI::write('Pending Super Admin prepared. Invitation delivery is separate.');

        return EXIT_SUCCESS;
    }
}
