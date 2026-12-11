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
use SensitiveParameter;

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
            || !$this->privateDirectory()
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
        $path = $this->directory.'/'.$id.'.eml';
        if (!$this->capture($path, $headers.$url."\r\n")) {
            return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
        }

        return CredentialDeliveryOutcome::DELIVERED;
    }

    /**
     * Verifies a private, non-aliased spool outside the web root
     */
    private function privateDirectory(): bool
    {
        $writable = realpath(WRITEPATH);
        $mode = @fileperms($this->directory);

        $root = $writable.DIRECTORY_SEPARATOR.'account-capture';

        return $writable !== false && ($this->directory === $root || str_starts_with($this->directory, $root.'/'))
            && realpath($this->directory) === $this->directory && is_dir($this->directory)
            && $mode !== false && ($mode & 0777) === 0700 && function_exists('posix_geteuid')
            && fileowner($this->directory) === posix_geteuid();
    }

    /**
     * Writes a complete private message atomically and never overwrites existing capture
     */
    private function capture(string $path, #[SensitiveParameter] string $message): bool
    {
        $stage = @tempnam($this->directory, '.invitation-');
        if ($stage === false) {
            return false;
        }
        try {
            if (dirname($stage) !== $this->directory || !@chmod($stage, 0600)) {
                return false;
            }
            if (@file_put_contents($stage, $message) !== strlen($message)) {
                return false;
            }
            if (@link($stage, $path)) {
                return true;
            }

            clearstatcache(true, $path);
            $mode = @fileperms($path);
            if (
                is_link($path) || !is_file($path) || $mode === false || ($mode & 0777) !== 0600
                || @filesize($path) !== strlen($message)
            ) {
                return false;
            }
            $existing = @file_get_contents($path);

            return is_string($existing) && hash_equals($message, $existing);
        } finally {
            unlink($stage);
        }
    }
}
