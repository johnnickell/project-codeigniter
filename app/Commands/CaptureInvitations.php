<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Services;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Throwable;

/**
 * Class CaptureInvitations
 */
final class CaptureInvitations extends BaseCommand
{
    protected $group = 'Accounts';
    protected $name = 'account:capture-invitations';
    protected $description = 'Captures due ordinary activation deliveries in the private local mailbox.';

    /**
     * Processes committed ordinary delivery work without exposing any account data
     */
    public function run(array $params): int
    {
        if (ENVIRONMENT !== 'development' || $params !== []) {
            CLI::error('Local account capture only; no arguments are accepted.');

            return EXIT_ERROR;
        }
        $captured = 0;
        $failed = false;
        try {
            Services::verifiedAccountBootstrapEvidence();
            $grants = Services::accountActivationStore();
            $actor = SystemId::generate();
            // Leave the separately admitted bootstrap generation to its own operator command.
            foreach ($grants->findDue(new DateTimeImmutable(), 20) as $work) {
                $id = $work->getDeliveryId();
                $grant = $id instanceof ActivationDeliveryId ? $grants->getByDeliveryId($id) : null;
                if (!$id instanceof ActivationDeliveryId || $grant === null || $grant->isBootstrap()) {
                    continue;
                }
                try {
                    Services::localInvitationCaptureBus($grant)->execute(new DeliverUserInvitation(
                        $actor,
                        $work->getUserId(),
                        $id
                    ));
                    $status = $grants->getByDeliveryId($id)->getDelivery()->getStatus();
                    if ($status === CredentialDeliveryStatus::DELIVERED) {
                        ++$captured;
                    } else {
                        $failed = true;
                    }
                } catch (Throwable) {
                    $failed = true;
                }
            }
        } catch (Throwable) {
            $failed = true;
        }
        CLI::write("Local invitations captured: $captured.");
        if ($failed) {
            CLI::error('Some capture work could not be confirmed. No invitation was reissued.');
        }

        return $failed ? EXIT_ERROR : EXIT_SUCCESS;
    }
}
