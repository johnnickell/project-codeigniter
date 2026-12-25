<?php

declare(strict_types=1);

namespace Tooling;

use RuntimeException;

/**
 * Class Command
 */
final class Command
{
    /**
     * Reads a successful native command without printing private configuration
     *
     * @param string[] $argv
     */
    public static function capture(array $argv, bool $diagnostics = false): string
    {
        $stderr = $diagnostics ? STDERR : ['file', '/dev/null', 'w'];
        $process = proc_open(array_values($argv), [STDIN, ['pipe', 'w'], $stderr], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start '.$argv[0]);
        }
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $status = proc_close($process);
        if ($status !== 0 || $output === false) {
            throw new RuntimeException('Could not read '.$argv[0].' '.$argv[1]." (exit {$status}).");
        }

        return $output;
    }

    /**
     * Streams a native command to the terminal and optionally a private build log
     *
     * @param string[] $argv
     * @param resource|null $log
     */
    public static function run(array $argv, mixed $log = null): int
    {
        $start = hrtime(true);
        if ($log !== null) {
            self::line($log, '+ '.implode(' ', array_map(escapeshellarg(...), $argv))."\n");
        }
        $descriptors = $log === null ? [STDIN, STDOUT, STDERR] : [
            ['file', '/dev/null', 'r'], ['pipe', 'w'], ['redirect', 1]
        ];
        // @phpstan-ignore argument.type (PHP requires an integer file descriptor in redirect specifications.)
        $process = proc_open(array_values($argv), $descriptors, $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start '.$argv[0]);
        }
        $readFailed = false;
        if ($log !== null) {
            try {
                while (!feof($pipes[1])) {
                    $chunk = fread($pipes[1], 8192);
                    if ($chunk === false) {
                        $readFailed = true;
                        break;
                    }
                    self::line($log, $chunk);
                }
            } finally {
                fclose($pipes[1]);
                $status = proc_close($process);
            }
            self::line($log, sprintf("[exit %d, %.3fs]\n", $status, (hrtime(true) - $start) / 1e9));
        } else {
            $status = proc_close($process);
        }
        if ($readFailed) {
            throw new RuntimeException('Could not read complete command output.');
        }

        return $status;
    }

    /**
     * Writes complete diagnostic bytes to the private log and terminal
     *
     * @param resource $log
     */
    public static function line($log, string $line): void
    {
        if (fwrite($log, $line) !== strlen($line) || !fflush($log)) {
            throw new RuntimeException('Build log could not be written.');
        }
        if ($log !== STDOUT) {
            fwrite(STDOUT, $line);
        }
    }
}
