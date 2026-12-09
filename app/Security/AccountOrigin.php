<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Class AccountOrigin
 */
final class AccountOrigin
{
    /**
     * Returns only canonical configured TLS authorities with optional non-default ports
     */
    public static function authority(string $origin): ?string
    {
        if (preg_match('/\Ahttps:\/\/([a-z0-9.-]+)(?::([1-9][0-9]{0,4}))?\z/', $origin, $matches) !== 1) {
            return null;
        }
        $port = $matches[2] ?? '';
        if (
            str_ends_with($matches[1], '.') || $port === '443' || (int) $port > 65535
            || filter_var($matches[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
        ) {
            return null;
        }

        return substr($origin, 8);
    }
}
