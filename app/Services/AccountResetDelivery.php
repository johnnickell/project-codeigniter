<?php

declare(strict_types=1);

namespace App\Services;

use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\DeliverPasswordResetHandler;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\ExpirePasswordResetDeliveryHandler;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\DeliverPasswordReset;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\ExpirePasswordResetDelivery;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantRepository;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use RuntimeException;

/**
 * Class AccountResetDelivery
 */
final readonly class AccountResetDelivery
{
    /**
     * Constructs AccountResetDelivery
     */
    public function __construct(
        private PasswordResetGrantRepository $store,
        private DeliverPasswordResetHandler $delivery,
        private ExpirePasswordResetDeliveryHandler $expiration,
        private Clock $clock
    ) {
    }

    /**
     * Processes a bounded batch of expired and ready local delivery work
     */
    public function capture(): int
    {
        $at = $this->clock->now();
        $actor = SystemId::generate();
        foreach ($this->store->findExpired($at, 20) as $work) {
            $id = $work->getDeliveryId();
            if (!$id instanceof PasswordResetDeliveryId) {
                throw new RuntimeException('Invalid expired password reset delivery work.');
            }
            $this->expiration->handle(CommandMessage::create(new ExpirePasswordResetDelivery(
                $actor,
                $work->getUserId(),
                $id,
                $at
            )));
        }
        $captured = 0;
        foreach ($this->store->findDue($at, 20) as $work) {
            $id = $work->getDeliveryId();
            if (!$id instanceof PasswordResetDeliveryId) {
                throw new RuntimeException('Invalid pending password reset delivery work.');
            }
            $this->delivery->handle(CommandMessage::create(new DeliverPasswordReset($actor, $work->getUserId(), $id)));
            $status = $this->store->getByDeliveryId($id)?->getDelivery()->getStatus();
            if ($status !== CredentialDeliveryStatus::DELIVERED) {
                throw new RuntimeException('Password reset capture was not confirmed.');
            }
            ++$captured;
        }

        return $captured;
    }
}
