<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Services;
use Throwable;

/**
 * Class CapturePasswordResets
 */
final class CapturePasswordResets extends BaseCommand
{
    protected $group = 'Accounts';
    protected $name = 'account:capture-password-resets';
    protected $description = 'Captures a bounded batch of due reset messages in the private local mailbox.';

    /**
     * Dispatches local password-reset delivery without printing any account data
     */
    public function run(array $params): int
    {
        if (ENVIRONMENT === 'production' || $params !== []) {
            CLI::error('Local account capture only; no arguments are accepted.');

            return EXIT_ERROR;
        }
        try {
            $count = Services::accountResetDelivery()->capture();
        } catch (Throwable) {
            CLI::error('Capture was not confirmed. Check committed delivery state and the private mailbox.');

            return EXIT_ERROR;
        }
        CLI::write("Local reset messages captured: $count.");

        return EXIT_SUCCESS;
    }
}
