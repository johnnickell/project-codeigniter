<?php

declare(strict_types=1);

namespace Tooling;

use RuntimeException;

/**
 * Class Source
 */
final class Source
{
    /**
     * Reads HEAD, index bytes, Git status, and every tracked or unignored path
     *
     * @return array{head: string, index: string, status: string, files: array<string, string>}
     */
    public static function snapshot(): array
    {
        clearstatcache(true);
        $head = trim(Command::capture(['git', 'rev-parse', '--verify', 'HEAD']));
        $indexPath = trim(Command::capture(['git', 'rev-parse', '--path-format=absolute', '--git-path', 'index']));
        $index = self::fileHash($indexPath);
        $command = ['git', '--no-optional-locks', '-c', 'core.fsmonitor=false', '-c', 'core.untrackedCache=false'];
        $status = Command::capture([...$command, 'status', '--porcelain=v1', '-z', '--untracked-files=all',
            '--ignore-submodules=none']);
        $paths = explode("\0", Command::capture([...$command, 'ls-files', '-z', '--cached', '--others',
            '--exclude-standard', '--deduplicate']));
        $files = [];
        foreach ($paths as $path) {
            if ($path === '') {
                continue;
            }
            // A formerly tracked child may now sit under a replaced (symlink) directory.
            $parent = dirname($path);
            while ($parent !== '.' && !is_link($parent)) {
                $parent = dirname($parent);
            }
            if ($parent !== '.') {
                $files[$path] = 'shadowed';
                continue;
            }
            if (!is_link($path) && is_dir($path)) {
                throw new RuntimeException('Cannot snapshot a nested repository or replaced tracked file: '.$path);
            }
            $files[$path] = self::entry($path);
        }
        ksort($files, SORT_STRING);
        if ($index !== self::fileHash($indexPath)) {
            throw new RuntimeException('Git index changed during the snapshot.');
        }

        return ['head' => $head, 'index' => $index, 'status' => hash('sha256', $status), 'files' => $files];
    }

    /**
     * Reads and hashes file data with failure on unreadable or missing bytes
     */
    public static function fileHash(string $path): string
    {
        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            throw new RuntimeException('Cannot hash '.$path);
        }

        return $hash;
    }

    /**
     * Creates a digest of an internally generated, deterministic array
     *
     * @param array<array-key, mixed> $data
     */
    public static function digest(array $data): string
    {
        return hash('sha256', serialize($data));
    }

    /**
     * Identifies a file, symlink, directory mode, or known absent entry
     */
    private static function entry(string $path): string
    {
        clearstatcache(true, $path);
        $info = @lstat($path);
        if ($info === false) {
            if (!self::parentMissing($path)) {
                throw new RuntimeException('Cannot stat '.$path);
            }

            return 'absent';
        }
        $mode = $info['mode'];
        $value = match ($mode & 0170000) {
            0100000 => self::fileHash($path),
            0040000 => 'directory',
            0120000 => readlink($path),
            default => throw new RuntimeException('Unsupported source or artifact type: '.$path)
        };
        if ($value === false) {
            throw new RuntimeException('Cannot read link '.$path);
        }

        return decoct($mode).':'.$value;
    }

    /**
     * Checks for intentional absence rather than unreadable directory or stat evidence
     */
    private static function parentMissing(string $path): bool
    {
        $parent = dirname($path);
        if (is_file($parent)) {
            return true;
        }
        if (is_dir($parent)) {
            $names = scandir($parent);

            return $names !== false && !in_array(basename($path), $names, true);
        }

        return $parent !== '.' && self::parentMissing($parent);
    }
}
