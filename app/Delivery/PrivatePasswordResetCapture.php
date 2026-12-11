<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Security\AccountOrigin;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetCredential;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantRepository;

/**
 * Class PrivatePasswordResetCapture
 */
final readonly class PrivatePasswordResetCapture implements CredentialDeliveryProvider
{
    /**
     * Constructs PrivatePasswordResetCapture
     */
    public function __construct(
        private PrivateAccountMailbox $mailbox,
        private string $origin,
        private PasswordResetGrantRepository $resets
    ) {
    }

    /**
     * Stores an admitted reset link in private local capture instead of sending mail
     */
    public function deliver(CredentialDeliveryInvocation $invocation): CredentialDeliveryOutcome
    {
        if (PHP_SAPI !== 'cli' || ENVIRONMENT === 'production' || AccountOrigin::authority($this->origin) === null) {
            return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
        }
        if ($invocation->getPurpose() !== 'password_reset') {
            return CredentialDeliveryOutcome::PERMANENT_FAILURE;
        }
        $id = $invocation->getIdempotencyId();
        $grant = $this->resets->getByDeliveryId(PasswordResetDeliveryId::fromString($id));
        $email = $invocation->getEmail()->toString();
        $raw = $invocation->getCredential();
        if (
            $grant === null || !$grant->isIssued()
            || $grant->getDelivery()->getStatus() !== CredentialDeliveryStatus::CLAIMED
            || $grant->getDelivery()->getEmail()->toString() !== $email
            || preg_match('/[\x00-\x1f\x7f]/', $email) !== 0 || preg_match('/\A[a-f0-9]{64}\z/', $raw) !== 1
            || !$grant->matchesCredential(PasswordResetCredential::fromString($raw))
        ) {
            return CredentialDeliveryOutcome::PERMANENT_FAILURE;
        }

        $url = $this->origin.'/reset-password/complete#user_id='.$grant->getUserId()->toString().'&credential='.$raw;
        $headers = "To: $email\r\nSubject: Reset your password\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n";

        $captured = $this->mailbox->deposit($id, $headers.$url."\r\n");

        return $captured ? CredentialDeliveryOutcome::DELIVERED : CredentialDeliveryOutcome::RETRYABLE_FAILURE;
    }
}
