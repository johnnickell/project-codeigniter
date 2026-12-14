<?php

declare(strict_types=1);

namespace Tooling;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Class Storage
 */
final class Storage
{
    /**
     * Resolves an output directory beneath the checkout or a verified canonical root
     */
    public static function directory(string $relative, string $root = ''): string
    {
        $directory = $root;
        foreach (explode('/', $relative) as $part) {
            $directory .= ($directory === '' ? '' : '/').$part;
            clearstatcache(true, $directory);
            if (is_link($directory) || (!is_dir($directory) && !mkdir($directory, 0700) && !is_dir($directory))) {
                throw new RuntimeException('Expected a checkout-owned directory at '.$directory);
            }
        }

        return $directory;
    }

    /**
     * Ensures a writable tool directory has no redirected children
     */
    public static function writableTree(string $path): void
    {
        $directory = self::directory($path);
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $entry) {
            if ($entry instanceof SplFileInfo && $entry->isLink()) {
                throw new RuntimeException('A writable tool path is redirected: '.$path);
            }
        }
    }

    /**
     * Checks that generated files cannot enter Git or overwrite tracked files
     */
    public static function ignored(string $path, string $root = '.'): void
    {
        $git = ['git', '-C', $root];
        if (Command::capture([...$git, 'ls-files', '-z', '--', $path]) !== '') {
            throw new RuntimeException('Generated path contains tracked source: '.$path);
        }
        Command::capture([...$git, 'check-ignore', '--quiet', '--no-index', '--', $path]);
    }

    /**
     * Acquires a non-blocking checkout lock on a retained file
     *
     * @return resource
     */
    public static function lock(string $path): mixed
    {
        if (is_link($path) || (file_exists($path) && !is_file($path))) {
            throw new RuntimeException('Expected an ordinary lock file at '.$path);
        }
        $handle = fopen($path, 'c');
        if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Checkout is busy or cannot lock '.$path.'; wait for the current verifier.');
        }

        return $handle;
    }

    /**
     * Reads an entire file or fails
     */
    public static function read(string $path): string
    {
        $value = file_get_contents($path);
        if ($value === false) {
            throw new RuntimeException('Could not read '.$path);
        }

        return $value;
    }

    /**
     * Writes a complete file or fails
     */
    public static function write(string $path, string $value): void
    {
        if (is_link($path) || file_put_contents($path, $value) !== strlen($value)) {
            throw new RuntimeException('Could not write '.$path);
        }
    }

    /**
     * Decodes a JSON object or list from an owning command or file
     *
     * @return array<array-key, mixed>
     */
    public static function json(string $value): array
    {
        $result = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($result)) {
            throw new RuntimeException('Expected JSON object or list.');
        }

        return $result;
    }
}
