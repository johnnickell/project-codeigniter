<?php

declare(strict_types=1);

namespace App\Services;

use LogicException;
use SensitiveParameter;

/**
 * Class PasswordTrace
 */
final class PasswordTrace
{
    /**
     * Runs a password operation without retaining arguments in PHP exception traces
     *
     * @param callable $operation
     *
     * @template T
     * @phpstan-param callable(): T $operation
     * @return T
     */
    public static function withoutArguments(#[SensitiveParameter] callable $operation): mixed
    {
        // Released validators and hashers have inner frames that accept raw passwords.
        $previous = null;
        if (!(bool) ini_get('zend.exception_ignore_args')) {
            $previous = ini_set('zend.exception_ignore_args', '1');
            if ($previous === false) {
                throw new LogicException('Password operations require argument-free exception traces.');
            }
        }
        try {
            return $operation();
        } finally {
            if ($previous !== null) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }
}
