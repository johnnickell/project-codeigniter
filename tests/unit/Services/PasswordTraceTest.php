<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PasswordTrace;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class PasswordTraceTest
 */
final class PasswordTraceTest extends TestCase
{
    public function test_failed_write_does_not_capture_arguments_and_restores_the_setting(): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            PasswordTrace::withoutArguments(static fn () => self::failWrite('synthetic argument'));
            self::fail('Expected the write failure to propagate.');
        } catch (RuntimeException $failure) {
            $frame = $failure->getTrace()[0];
            self::assertSame('failWrite', $frame['function']);
            self::assertFalse(array_key_exists('args', $frame), 'The trace retained arguments.');
            self::assertFalse((bool) ini_get('zend.exception_ignore_args'));
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }

    /**
     * Simulates an unexpected write failure in a frame without SensitiveParameter
     */
    private static function failWrite(string $value): void
    {
        throw new RuntimeException('Synthetic write failure', strlen($value));
    }
}
