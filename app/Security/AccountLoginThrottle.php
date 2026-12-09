<?php

declare(strict_types=1);

namespace App\Security;

use CodeIgniter\Throttle\ThrottlerInterface;
use Fight\AccessControl\Application\AccessControl\User\Service\LoginThrottle;
use Fight\Common\Domain\Value\Internet\EmailAddress;

/**
 * Class AccountLoginThrottle
 */
final readonly class AccountLoginThrottle implements LoginThrottle
{
    /**
     * Constructs AccountLoginThrottle
     */
    public function __construct(private ThrottlerInterface $throttler)
    {
    }

    /**
     * @inheritDoc
     */
    public function allows(EmailAddress $email): bool
    {
        return $this->throttler->check('account_login_total', 60, 60, 1) === true
            && $this->throttler->check('account_login_'.hash('sha256', $email->canonical()), 6, 60, 1) === true;
    }
}
