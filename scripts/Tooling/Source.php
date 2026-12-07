<?php

declare(strict_types=1);

namespace Tooling;

use FilesystemIterator;
use RuntimeException;

/**
 * Class Source
 */
final class Source
{
    private const LINK = 'link:';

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
     * Identifies cache inputs distinct from administrative planning metadata and Git state
     *
     * @param array<string, string> $files
     * @param array{id: string, start: string, image: string} $runtime
     */
    public static function application(array $files, array $runtime): string
    {
        $environment = self::entry('.env');
        // A host symlink destination need not be the file that the container reads.
        foreach (['.env' => $environment] + $files as $path => $entry) {
            if ($entry === 'shadowed' || str_starts_with($entry, self::LINK)) {
                throw new RuntimeException('Evidence reuse does not follow redirected application inputs: '.$path);
            }
        }
        $governing = '~/(agents|adr)/|/(CONVENTIONS|AGENTS|CLAUDE|SKILL)\.md$|_TEMPLATE\.md$~';
        $files = array_filter($files, static fn (string $path): bool => !str_starts_with($path, 'planning/')
            || !str_ends_with($path, '.md') || preg_match($governing, $path) === 1, ARRAY_FILTER_USE_KEY);
        $dependencies = self::tree('vendor');
        if ($dependencies === 'absent') {
            throw new RuntimeException('Vendor became unavailable.');
        }

        return self::digest([$files, $dependencies, $environment, $runtime]);
    }

    /**
     * Reads generated artifacts that must still match before evidence can be reused
     */
    public static function outputs(): string
    {
        $config = Storage::json(Storage::read('etc/local-tooling.json'));
        $hashes = [];
        foreach ($config['outputs'] as $path) {
            $hashes[] = self::tree($path);
        }
        foreach (['coverage.php', 'junit.xml', 'summary.json', 'html/index.html'] as $artifact) {
            self::fileHash('var/reports/coverage/'.$artifact);
        }

        return self::digest($hashes);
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

        $type = ($mode & 0170000) === 0120000 ? self::LINK : '';

        return $type.decoct($mode).':'.$value;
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

    /**
     * Reads a generated or installed tree without accepting redirected contents
     */
    private static function tree(string $path): string
    {
        $entry = self::entry($path);
        if (str_starts_with($entry, self::LINK)) {
            throw new RuntimeException('Evidence reuse does not follow redirected dependencies or artifacts: '.$path);
        }
        if (!is_dir($path)) {
            return $entry;
        }
        $children = [];
        foreach (new FilesystemIterator($path) as $name => $child) {
            $children[basename((string) $name)] = self::tree((string) $name);
        }
        ksort($children, SORT_STRING);

        return self::digest([$entry, $children]);
    }
}
