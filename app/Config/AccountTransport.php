<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;
use Fight\Common\Application\Error\Exception\ServiceUnavailable;

/**
 * Class AccountTransport
 */
final class AccountTransport extends BaseConfig
{
    public string $origin = '';
    public string $bootstrapEmail = '';
    public string $csrfKey = '';
    public string $invitationKey = '';
    public string $accessKey = '';
    // Encrypts reset credentials staged for private local capture, not passwords or access tokens.
    public string $resetKey = '';

    /**
     * Requires an independent signing key with no local or production default
     */
    public function accessSigningKey(): string
    {
        if (
            preg_match('/\A[a-f0-9]{64}\z/', $this->accessKey) !== 1
            || in_array($this->accessKey, [$this->csrfKey, $this->invitationKey, $this->resetKey], true)
        ) {
            throw new ServiceUnavailable();
        }

        return $this->accessKey;
    }

    /**
     * Requires an activation staging key separate from browser signing keys
     */
    public function activationEncryptionKey(): string
    {
        if (
            preg_match('/\A[a-f0-9]{64}\z/', $this->invitationKey) !== 1
            || in_array($this->invitationKey, [$this->csrfKey, $this->accessKey, $this->resetKey], true)
        ) {
            throw new ServiceUnavailable();
        }

        return $this->invitationKey;
    }

    /**
     * Requires a local capture key and rejects operations when private staging is unavailable
     */
    public function requireLocalResetCaptureKey(): string
    {
        if (!$this->canStageLocalPasswordResets()) {
            throw new ServiceUnavailable();
        }

        return $this->resetKey;
    }

    /**
     * Checks local reset staging readiness without exposing the key or throwing when unavailable
     */
    public function canStageLocalPasswordResets(): bool
    {
        return ENVIRONMENT !== 'production' && preg_match('/\A[a-f0-9]{64}\z/', $this->resetKey) === 1
            && !in_array($this->resetKey, [$this->accessKey, $this->invitationKey, $this->csrfKey], true);
    }
}
