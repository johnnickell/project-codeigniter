<?php

declare(strict_types=1);

namespace App\Services;

use App\Delivery\PrivateInvitationCapture;
use App\Persistence\AccountActivationStore;
use App\Persistence\AccountPolicy;
use App\Persistence\AccountUserStore;
use App\Security\AccountOrigin;
use App\Security\InvitationSecrets;
use DateInterval;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\DeliverUserInvitationHandler;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\User\Event\UserInvited;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use RuntimeException;

/**
 * Class FirstAdministrator
 */
final readonly class FirstAdministrator
{
    /**
     * Constructs FirstAdministrator
     */
    public function __construct(
        private AccountPolicy $policy,
        private AccountUserStore $users,
        private AccountActivationStore $grants,
        private TransactionalUnitOfWork $transactions,
        private InvitationSecrets $secrets,
        private Clock $clock,
        private EventDispatcher $events,
        private string $origin,
        private string $captureDirectory
    ) {
    }

    /**
     * Creates or resumes one explicit reservation and invokes at most one due delivery
     */
    public function invite(EmailAddress $email): CredentialDeliveryStatus
    {
        if (PHP_SAPI !== 'cli' || ENVIRONMENT === 'production' || AccountOrigin::authority($this->origin) === null) {
            throw new RuntimeException('Local invitation setup is unavailable.');
        }
        $actor = SystemId::generate();
        $current = $this->policy->reservedAdministrator();
        if ($current !== null) {
            $user = $this->users->getById($current);
            $grant = $this->grants->getLatestByUserId($current);
            if ($user === null || $grant === null || $user->getEmail()->canonical() !== $email->canonical()) {
                throw new RuntimeException('The existing reservation does not match this setup request.');
            }
        } else {
            $grant = $this->reserve($email);
            $this->events->trigger(new UserInvited(
                $actor,
                $grant->getUserId(),
                $grant->getDelivery()->getId(),
                $email,
                $grant->getDelivery()->getDueAt()
            ));
        }

        if ($grant->getDelivery()->isDueAt($this->clock->now())) {
            $handler = new DeliverUserInvitationHandler(
                $this->grants,
                $this->transactions,
                $this->secrets,
                new PrivateInvitationCapture($this->captureDirectory, $this->origin, $grant),
                $this->clock,
                $this->events
            );
            $handler->handle(CommandMessage::create(new DeliverUserInvitation(
                $actor,
                $grant->getUserId(),
                $grant->getDelivery()->getId()
            )));
        }
        $latest = $this->grants->getById($grant->getId());
        if ($latest === null) {
            throw new RuntimeException('Could not confirm the invitation delivery state.');
        }

        return $latest->getDelivery()->getStatus();
    }

    /**
     * Stores the pending identity, role reservation and encrypted grant together
     */
    private function reserve(EmailAddress $email): ActivationGrant
    {
        /** @var ActivationGrant $grant */
        $grant = $this->transactions->commitTransactional(function () use ($email): ActivationGrant {
            $at = $this->clock->now();
            $administrator = $this->policy->administrator();
            $user = User::invite(UserId::generate(), $email, $at);
            $user->assignRole($administrator->getId(), $at);
            if (!$this->users->addWithRoleAssignments($user, [$administrator])) {
                throw new RuntimeException('The administrator reservation changed.');
            }
            $credential = $this->secrets->generate();
            $grant = ActivationGrant::issue(
                ActivationOrigin::PRIVATE_INVITATION,
                $user->getId(),
                $credential,
                $at,
                $at->add(new DateInterval('P7D')),
                $email,
                $this->secrets->encrypt($credential->toString())
            );
            if (!$this->grants->add($grant)) {
                throw new RuntimeException('Could not reserve the first invitation.');
            }

            return $grant;
        });

        return $grant;
    }
}
