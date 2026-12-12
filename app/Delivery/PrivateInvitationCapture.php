<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Security\AccountOrigin;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;

/**
 * Class PrivateInvitationCapture
 */
final readonly class PrivateInvitationCapture implements CredentialDeliveryProvider
{
    /**
     * Constructs PrivateInvitationCapture
     */
    public function __construct(private string $directory, private string $origin, private ActivationGrant $grant)
    {
    }

    /**
     * Stores one admitted invitation locally without opening a mail transport
     *
     * @phpstan-impure
     */
    public function deliver(CredentialDeliveryInvocation $invocation): CredentialDeliveryOutcome
    {
        if (
            PHP_SAPI !== 'cli' || ENVIRONMENT === 'production' || AccountOrigin::authority($this->origin) === null
        ) {
            return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
        }

        $delivery = $this->grant->getDelivery();
        $id = $delivery->getId()->toString();
        $email = $delivery->getEmail()->toString();
        $raw = $invocation->getCredential();
        if (
            !$this->grant->isIssued() || $this->grant->getOrigin() !== ActivationOrigin::PRIVATE_INVITATION
            || $invocation->getActivationOrigin() !== ActivationOrigin::PRIVATE_INVITATION
            || $invocation->getIdempotencyId() !== $id || $invocation->getEmail()->toString() !== $email
            || preg_match('/[\x00-\x1f\x7f]/', $email) !== 0 || preg_match('/\A[a-f0-9]{64}\z/', $raw) !== 1
            || !$this->grant->matchesCredential(ActivationCredential::fromString($raw))
        ) {
            return CredentialDeliveryOutcome::PERMANENT_FAILURE;
        }

        $url = $this->origin.'/activate#user_id='.$this->grant->getUserId()->toString().'&credential='.$raw;
        $headers = "To: $email\r\nSubject: Activate your account\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n";
        if (!new PrivateAccountMailbox($this->directory)->deposit($id, $headers.$url."\r\n")) {
            return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
        }

        return CredentialDeliveryOutcome::DELIVERED;
    }
}
