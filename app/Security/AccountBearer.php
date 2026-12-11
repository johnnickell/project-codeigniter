<?php

declare(strict_types=1);

namespace App\Security;

use DateTimeInterface;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthenticationContext;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthenticationContextProvider;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Auth\Exception\TokenException;
use Fight\Common\Application\Auth\Security\TokenDecoder;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Domain\Exception\DomainException;
use SensitiveParameter;

/**
 * Class AccountBearer
 */
final readonly class AccountBearer implements AuthenticationContextProvider
{
    /**
     * Constructs AccountBearer
     */
    public function __construct(private TokenDecoder $decoder, #[SensitiveParameter] private string $header)
    {
    }

    /**
     * Checks the account token's signature and exact access lifetime before resolving live authority
     */
    public function getAuthenticationContext(): AuthenticationContext
    {
        if (
            strlen($this->header) > 2055
            || preg_match('/\ABearer ([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)\z/i', $this->header, $parts) !== 1
        ) {
            throw new AuthenticationRequired();
        }
        try {
            $claims = $this->decoder->decode($parts[1]);
            $issued = $claims['iat'] ?? null;
            $expires = $claims['exp'] ?? null;
            $version = $claims['auth_version'] ?? null;
            $user = $claims['sub'] ?? null;
            $session = $claims['sid'] ?? null;
            $now = time();
            if (
                count($claims) !== 6 || ($claims['type'] ?? null) !== 'access'
                || !$issued instanceof DateTimeInterface || !$expires instanceof DateTimeInterface
                || $issued->getTimestamp() > $now || $expires->getTimestamp() <= $now
                || $expires->getTimestamp() - $issued->getTimestamp() !== 900
                || !is_int($version) || $version < 1 || !is_string($user) || !is_string($session)
            ) {
                throw new AuthenticationRequired();
            }

            return new AuthenticationContext(
                UserId::fromString($user),
                RefreshSessionId::fromString($session),
                $version
            );
        } catch (TokenException | DomainException) {
            throw new AuthenticationRequired();
        }
    }
}
