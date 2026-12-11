<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Services;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use Throwable;

/**
 * Class InviteFirstAdministrator
 */
final class InviteFirstAdministrator extends BaseCommand
{
    protected $group = 'Accounts';
    protected $name = 'account:invite-first-admin';
    protected $description = 'Reserves the first administrator and captures the private invitation locally.';
    protected $usage = 'account:invite-first-admin <email>';

    /**
     * Runs one explicit local setup attempt without printing account data or credentials
     */
    public function run(array $params): int
    {
        $email = $params[0] ?? null;
        if (ENVIRONMENT === 'production' || count($params) !== 1 || !is_string($email)) {
            CLI::error('Local setup only. Supply one administrator email.');

            return EXIT_ERROR;
        }
        try {
            $status = Services::firstAdministrator()->invite(EmailAddress::fromString($email));
        } catch (Throwable) {
            CLI::error('Setup could not confirm its outcome. Check local configuration and committed state.');

            return EXIT_ERROR;
        }
        if ($status !== CredentialDeliveryStatus::DELIVERED) {
            CLI::error('Local capture is not confirmed. Current delivery status: '.$status->value);

            return EXIT_ERROR;
        }
        CLI::write('Local invitation capture was recorded. Find the private message in writable/account-capture/.');

        return EXIT_SUCCESS;
    }
}
