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

    /**
     * Requires an independent signing key with no local or production default
     */
    public function accessSigningKey(): string
    {
        if (
            preg_match('/\A[a-f0-9]{64}\z/', $this->accessKey) !== 1
            || $this->accessKey === $this->csrfKey || $this->accessKey === $this->invitationKey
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
            || $this->invitationKey === $this->csrfKey || $this->invitationKey === $this->accessKey
        ) {
            throw new ServiceUnavailable();
        }

        return $this->invitationKey;
    }
}
