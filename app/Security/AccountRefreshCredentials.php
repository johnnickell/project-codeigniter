<?php

declare(strict_types=1);

namespace App\Security;

use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\RefreshCredentialGenerator;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;

/**
 * Class AccountRefreshCredentials
 */
final readonly class AccountRefreshCredentials implements RefreshCredentialGenerator
{
    /**
     * @inheritDoc
     */
    public function generate(): RefreshCredential
    {
        return RefreshCredential::fromString(bin2hex(random_bytes(32)));
    }
}
