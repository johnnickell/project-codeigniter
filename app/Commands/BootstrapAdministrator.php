<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Services;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use Throwable;

/**
 * Class BootstrapAdministrator
 */
final class BootstrapAdministrator extends BaseCommand
{
    protected $group = 'Accounts';
    protected $name = 'access:bootstrap:admin';
    protected $description = 'Prepares the first User as a pending Super Admin. Retain the printed User ID.';
    protected $usage = 'access:bootstrap:admin EMAIL --confirm';
    protected $options = ['--confirm' => 'Confirm setup for the supplied email address.'];

    /**
     * Validates local operator intent and retains the attempt ID before dispatch
     */
    public function run(array $params): int
    {
        $address = $params[0] ?? null;
        if (
            PHP_SAPI !== 'cli' || ENVIRONMENT !== 'development' || !is_string($address)
            || count($params) !== 2 || !array_key_exists('confirm', $params) || $params['confirm'] !== null
        ) {
            CLI::error('Run local development bootstrap with an email address and --confirm.');

            return EXIT_ERROR;
        }

        try {
            $email = EmailAddress::fromString(EmailAddress::fromString(trim($address))->canonical());
        } catch (DomainException) {
            CLI::error('Supply a valid email address for the pending Super Admin.');

            return EXIT_ERROR;
        }

        try {
            Services::verifiedAccountBootstrapEvidence();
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
            CLI::error('Bootstrap setup is closed for this installation. Check eligibility and the managed catalog.');

            return EXIT_ERROR;
        } catch (Throwable) {
            CLI::error('Bootstrap could not confirm its outcome. Inspect this User ID before retrying.');

            return EXIT_ERROR;
        }

        CLI::write('Pending Super Admin prepared. Invitation delivery is separate.');

        return EXIT_SUCCESS;
    }
}
