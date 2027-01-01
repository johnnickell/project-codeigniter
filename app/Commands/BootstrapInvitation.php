<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Services;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\ResendInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\RetryInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\FindInvitationDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\StateConflict;
use Throwable;

/**
 * Class BootstrapInvitation
 */
final class BootstrapInvitation extends BaseCommand
{
    protected $group = 'Accounts';
    protected $name = 'access:bootstrap:invitation';
    protected $description = 'Inspects or recovers the invitation for a retained bootstrap User ID.';
    protected $usage = 'access:bootstrap:invitation USER_ID [deliver|retry|resend DELIVERY_ID --confirm]';
    protected $arguments = [
        'USER_ID' => 'The User ID printed by bootstrap setup.',
        'deliver' => 'Capture an .eml in the private mode-0700 writable/account-capture/ directory.',
        'retry'   => 'Reuse the current retryable delivery generation.',
        'resend'  => 'Replace the current permanently failed, unexpired generation for the same User.'
    ];
    protected $options = ['--confirm' => 'Confirm a write to the exact current delivery ID.'];

    /**
     * Runs local invitation inspection or an admitted exact-generation operation
     */
    public function run(array $params): int
    {
        $user = $params[0] ?? null;
        $operation = $params[1] ?? null;
        $delivery = $params[2] ?? null;
        $inspect = count($params) === 1;
        if (
            PHP_SAPI !== 'cli' || ENVIRONMENT !== 'development' || !is_string($user)
            || (!$inspect && (
                count($params) !== 4 || !in_array($operation, ['deliver', 'retry', 'resend'], true)
                || !is_string($delivery) || !array_key_exists('confirm', $params) || $params['confirm'] !== null
            ))
        ) {
            CLI::error('In local development, supply a User ID. Confirm any write with its exact delivery ID.');

            return EXIT_ERROR;
        }

        try {
            $userId = UserId::fromString($user);
            $deliveryId = is_string($delivery) ? ActivationDeliveryId::fromString($delivery) : null;
            $original = Services::verifiedAccountBootstrapEvidence()->originalDelivery($userId);
            if ($original === null) {
                CLI::error('No committed bootstrap record was verified. Inspect the installation before retrying.');

                return EXIT_ERROR;
            }

            CLI::write('Bootstrap User ID: '.$userId->toString());
            CLI::write('Original activation delivery ID: '.$original->toString());
            $queries = Services::accountBootstrapQueries();
            $userView = $queries->fetch(new GetUserById($userId));
            if ($inspect && $userView instanceof UserView) {
                CLI::write('Current User state: '.$userView->getState()->value);
            }
            $invitation = $queries->fetch(new FindInvitationDeliveryStatus($userId));
            if (
                !$userView instanceof UserView || !$invitation instanceof InvitationDeliveryStatusView
                || !$invitation->isBootstrap()
            ) {
                CLI::write('No current bootstrap invitation was verified.');

                return $inspect ? EXIT_SUCCESS : EXIT_ERROR;
            }

            if ($deliveryId === null) {
                CLI::write('Current activation delivery ID: '.$invitation->getActivationDeliveryId()->toString());
                CLI::write('Current delivery status: '.$invitation->getStatus()->value);
                CLI::write('Current expiry: '.$invitation->getExpiresAt()->format(DATE_ATOM));

                return EXIT_SUCCESS;
            }
            if (
                $userView->getState() !== UserState::PENDING_ACTIVATION
                || !$invitation->getActivationDeliveryId()->equals($deliveryId)
            ) {
                throw new StateConflict();
            }

            $actor = Services::accountBootstrapActor();
            $command = match ($operation) {
                'deliver' => new DeliverUserInvitation($actor, $userId, $deliveryId),
                'retry' => new RetryInvitationDelivery($actor, $userId, $deliveryId),
                'resend' => new ResendInvitationDelivery($actor, $userId, $deliveryId),
                default => throw new StateConflict()
            };
            Services::accountBootstrapInvitationBus($operation === 'deliver' ? $deliveryId : null)->execute($command);
            if ($operation === 'deliver') {
                $current = $queries->fetch(new FindInvitationDeliveryStatus($userId));
                if (
                    !$current instanceof InvitationDeliveryStatusView || !$current->isBootstrap()
                    || !$current->getActivationDeliveryId()->equals($deliveryId)
                ) {
                    CLI::error('Local capture could not be verified. Inspect this same User ID.');

                    return EXIT_ERROR;
                }
                CLI::write('Current delivery status: '.$current->getStatus()->value);

                return $current->getStatus() === CredentialDeliveryStatus::DELIVERED ? EXIT_SUCCESS : EXIT_ERROR;
            }
        } catch (ResourceNotFound) {
            CLI::write('No current bootstrap User was found.');

            return $inspect ? EXIT_SUCCESS : EXIT_ERROR;
        } catch (StateConflict) {
            CLI::error('Bootstrap invitation operation refused. Inspect the current generation.');

            return EXIT_ERROR;
        } catch (Throwable) {
            CLI::error('Bootstrap invitation operation could not confirm its outcome. Inspect this same User ID.');

            return EXIT_ERROR;
        }

        CLI::write('Invitation recovery recorded. Inspect this User ID for current delivery status.');

        return EXIT_SUCCESS;
    }
}
