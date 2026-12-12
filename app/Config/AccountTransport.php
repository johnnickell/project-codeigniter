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
    public string $csrfKey = '';
    public string $invitationKey = '';
    public string $accessKey = '';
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
     * Requires an invitation key separate from browser signing keys
     */
    public function localInvitationKey(): string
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
     * Requires a local reset delivery key separate from every other account key
     */
    public function localResetKey(): string
    {
        return $this->configuredLocalResetKey() ?? throw new ServiceUnavailable();
    }

    /**
     * Returns the reset key only when local reset delivery is configured
     */
    public function configuredLocalResetKey(): ?string
    {
        if (
            ENVIRONMENT === 'production' || preg_match('/\A[a-f0-9]{64}\z/', $this->resetKey) !== 1
            || in_array($this->resetKey, [$this->accessKey, $this->invitationKey, $this->csrfKey], true)
        ) {
            return null;
        }

        return $this->resetKey;
    }
}
