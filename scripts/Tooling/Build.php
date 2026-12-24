<?php

declare(strict_types=1);

namespace Tooling;

use RuntimeException;
use Throwable;

/**
 * Class Build
 */
final class Build
{
    private int $signal = 0;

    /**
     * Runs the canonical gate with fresh application checks
     *
     * @param boolean $native
     * @param array{head: string, index: string, status: string, files: array<string, string>} $before
     */
    public function run(bool $native, array $before): int
    {
        $root = getcwd();
        if ($root === false) {
            throw new RuntimeException('Cannot read the working directory.');
        }
        $project = 'native';
        if (!$native) {
            $selection = Storage::json(Command::capture(['sh', 'scripts/project-app', 'output'], true));
            $project = $selection['compose_project'] ?? null;
            if (
                ($selection['checkout'] ?? null) !== $root || !is_string($project)
                || preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $project) !== 1
            ) {
                throw new RuntimeException('fight-project output did not identify the current checkout.');
            }
        }
        foreach (['.runs/cache', 'var/cache/', 'var/reports/coverage'] as $path) {
            Storage::ignored($path);
        }
        $path = '.runs/build/verification/'.$project;
        $registrations = Command::capture(['git', 'worktree', 'list', '--porcelain', '-z']);
        $main = explode("\0", substr($registrations, strlen('worktree ')), 2)[0];
        if (!str_starts_with($registrations, 'worktree ') || realpath($main) !== $main) {
            throw new RuntimeException('Cannot locate the registered main checkout for build evidence.');
        }
        Storage::ignored($path, $main);
        $evidence = Storage::directory($path, $main);
        $lock = Storage::lock($evidence.'/checkout.lock');
        try {
            pcntl_async_signals(true);
            foreach ([SIGHUP, SIGINT, SIGTERM] as $signal) {
                pcntl_signal($signal, function (int $number): void {
                    $this->signal = $number;
                });
            }
            $directory = Storage::directory(bin2hex(random_bytes(12)), $evidence);
            $log = fopen($directory.'/build.log', 'xb');
            if ($log === false) {
                throw new RuntimeException('Could not create a private build log.');
            }
            try {
                return $this->verify($native, $root, $project, $directory, $log, $before);
            } finally {
                fclose($log);
            }
        } finally {
            fclose($lock);
        }
    }

    /**
     * Records the exit and the final source/index snapshot on any outcome
     *
     * @param boolean $native
     * @param string $root
     * @param string $project
     * @param string $directory
     * @param resource $log
     * @param array{head: string, index: string, status: string, files: array<string, string>} $before
     */
    private function verify(
        bool $native,
        string $root,
        string $project,
        string $directory,
        $log,
        array $before
    ): int {
        $started = hrtime(true);
        Command::line($log, 'Build log: '.$directory."/build.log\n");
        $after = null;
        $status = 1;
        try {
            Command::line($log, 'Starting source/index snapshot: '.Source::digest($before)."\n");
            $status = $this->runChecks($native, $root, $directory, $log);
        } catch (Throwable $error) {
            Command::line($log, 'Build incomplete: '.$error->getMessage()."\n");
        } finally {
            try {
                $after = Source::snapshot();
                Command::line($log, 'Final source/index snapshot: '.Source::digest($after)."\n");
            } catch (Throwable $error) {
                Command::line($log, 'Final source/index evidence unavailable: '.$error->getMessage()."\n");
            }
        }
        if ($after !== $before) {
            Command::line($log, "Source/index changed or evidence is incomplete; nothing was restored.\n");
            $status = $status === 0 ? 1 : $status;
        } else {
            Command::line($log, "Tracked and unignored files, modes, HEAD, index and status unchanged.\n");
        }
        if ($this->signal !== 0) {
            $status = 128 + $this->signal;
            Command::line($log, 'Interrupted by signal '.$this->signal."; no success recorded.\n");
        }
        Command::line($log, sprintf(
            "Build exit %d, %.3fs, host PHP peak %.1f MiB.\n",
            $status,
            (hrtime(true) - $started) / 1e9,
            memory_get_peak_usage(true) / 1048576
        ));
        $result = [
            'exit'          => $status,
            'checkout'      => $root,
            'project'       => $project,
            'head'          => $before['head'],
            'source_before' => Source::digest($before),
            'source_after'  => $after === null ? null : Source::digest($after)
        ];
        if ($this->signal !== 0) {
            $result['exit'] = $status = 128 + $this->signal;
        }
        Storage::write($directory.'/result.json', json_encode($result, JSON_THROW_ON_ERROR)."\n");

        return $status;
    }

    /**
     * Runs planning and the fresh application phases in order
     *
     * @param boolean $native
     * @param string $root
     * @param string $directory
     * @param resource $log
     */
    private function runChecks(bool $native, string $root, string $directory, $log): int
    {
        $planning = Command::run(['./bin/planning-check'], $log);
        if ($planning !== 0 || $this->interrupted()) {
            Command::line($log, "Application checks did not run.\n");

            return $planning;
        }
        $writable = ['.runs/cache', 'var/cache', 'var/reports', 'writable/cache', 'writable/logs',
            'writable/fight-common-storage'];
        foreach ($writable as $path) {
            Storage::writableTree($path);
        }
        $scratch = Storage::directory('var/cache/build/'.basename($directory));
        $home = Storage::directory($scratch.'/composer');
        // Composer may look in default repositories even for `prohibits php --locked`.
        Storage::write($home.'/config.json', '{"repositories":{"packagist.org":false}}'."\n");
        $phaseRoot = $native ? $root : '/app';
        $command = ['env', 'XDEBUG_MODE=off', 'COMPOSER_DISABLE_NETWORK=1', 'COMPOSER_NO_INTERACTION=1',
            'COMPOSER_HOME='.$phaseRoot.'/'.$home, 'COMPOSER_CACHE_DIR='.$phaseRoot.'/var/cache/composer',
            'php', 'scripts/build-phases.php'];
        if ($native) {
            Command::line($log, "Native application PHP; running fresh application checks without Docker.\n");
            $check = [...$command, '--native'];
        } else {
            $proof = $scratch.'/mount';
            Storage::write($proof, random_bytes(32));
            $check = ['./bin/exec', ...$command, '--run', $proof, Source::fileHash($proof)];
            Command::line($log, "Running fresh application checks in the selected app service.\n");
        }
        $status = $this->interrupted() ? 1 : Command::run($check, $log);
        if ($status === 0 && !$this->interrupted()) {
            foreach (['coverage.php', 'junit.xml', 'summary.json', 'html/index.html'] as $artifact) {
                if (!is_readable('var/reports/coverage/'.$artifact)) {
                    throw new RuntimeException('Missing or unreadable coverage report: '.$artifact);
                }
            }
        }

        return $status;
    }

    /**
     * Checks for a signal received during native command execution
     *
     * @phpstan-impure
     */
    private function interrupted(): bool
    {
        pcntl_signal_dispatch();

        return $this->signal !== 0;
    }
}
