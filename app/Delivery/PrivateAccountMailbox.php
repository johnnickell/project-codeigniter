<?php

declare(strict_types=1);

namespace App\Delivery;

use SensitiveParameter;

/**
 * Class PrivateAccountMailbox
 */
final readonly class PrivateAccountMailbox
{
    /**
     * Constructs PrivateAccountMailbox
     */
    public function __construct(private string $directory)
    {
    }

    /**
     * Stores one complete local message without overwriting a prior capture
     */
    public function deposit(string $id, #[SensitiveParameter] string $message): bool
    {
        if (
            PHP_SAPI !== 'cli' || ENVIRONMENT === 'production' || !$this->privateDirectory()
            || preg_match('/\A[0-9a-f-]{36}\z/', $id) !== 1
        ) {
            return false;
        }
        $path = $this->directory.'/'.$id.'.eml';
        $stage = @tempnam($this->directory, '.message-');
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

    /**
     * Checks the owned mode-0700 non-aliased spool outside the web root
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
}
