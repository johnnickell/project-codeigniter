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
    private const POINTER = 'var/build.json';
    private const PHASE_ENV = ['env', 'XDEBUG_MODE=off', 'COMPOSER_DISABLE_NETWORK=1', 'COMPOSER_NO_INTERACTION=1'];

    private int $signal = 0;

    /**
     * Runs the canonical gate or verifies the exact previous application result
     */
    public function run(bool $force, bool $native): int
    {
        putenv('GIT_OPTIONAL_LOCKS=0');
        putenv('GIT_NO_LAZY_FETCH=1');
        $root = getcwd();
        if ($root === false) {
            throw new RuntimeException('Cannot read the working directory.');
        }
        $runtime = new Runtime($root);
        $paths = ['.runs/cache', 'var/cache/', 'var/reports/coverage'];
        foreach ($native ? $paths : [...$paths, self::POINTER] as $path) {
            Storage::ignored($path);
        }
        Storage::directory('var');
        $lock = $runtime->checkoutLock();
        try {
            pcntl_async_signals(true);
            foreach ([SIGHUP, SIGINT, SIGTERM] as $signal) {
                pcntl_signal($signal, function (int $number): void {
                    $this->signal = $number;
                });
            }
            $directory = Storage::directory(bin2hex(random_bytes(12)), $runtime->verificationEvidence());
            $log = fopen($directory.'/build.log', 'xb');
            if ($log === false) {
                throw new RuntimeException('Could not create a private build log.');
            }
            try {
                return $this->verify($force, $native, $runtime, $directory, $log);
            } finally {
                fclose($log);
            }
        } finally {
            fclose($lock);
        }
    }

    /**
     * Records the result only after a final source/index snapshot on any outcome
     *
     * @param boolean $force
     * @param boolean $native
     * @param Runtime $runtime
     * @param string $directory
     * @param resource $log
     */
    private function verify(bool $force, bool $native, Runtime $runtime, string $directory, $log): int
    {
        $started = hrtime(true);
        Command::line($log, 'Build log: '.$directory."/build.log\n");
        $before = $after = null;
        $status = 1;
        $key = $outputs = $reused = null;
        try {
            $before = Source::snapshot();
            Command::line($log, 'Starting source/index snapshot: '.Source::digest($before)."\n");
            $status = $this->runChecks(
                $force,
                $native,
                $runtime,
                $directory,
                $log,
                $before['files'],
                $key,
                $outputs,
                $reused
            );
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
        if ($before === null || $after !== $before) {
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
            'checkout'      => $runtime->root,
            'project'       => $runtime->project,
            'head'          => $before['head'] ?? null,
            'source_before' => $before === null ? null : Source::digest($before),
            'source_after'  => $after === null ? null : Source::digest($after),
            'application'   => $key,
            'outputs'       => $outputs,
            'reused'        => $reused,
            'log'           => Source::fileHash($directory.'/build.log')
        ];
        if ($this->signal !== 0) {
            $result['exit'] = $status = 128 + $this->signal;
        }
        Storage::write($directory.'/result.json', json_encode($result, JSON_THROW_ON_ERROR)."\n");
        if ($status === 0 && $key !== null && $outputs !== null && $reused === null) {
            Storage::write(self::POINTER, json_encode([
                'run'    => basename($directory),
                'result' => Source::fileHash($directory.'/result.json')
            ], JSON_THROW_ON_ERROR)."\n");
        }

        return $status;
    }

    /**
     * Runs fresh planning and runtime checks before attempting application reuse
     *
     * @param boolean $force
     * @param boolean $native
     * @param Runtime $runtime
     * @param string $directory
     * @param resource $log
     * @param array<string, string> $files
     * @param string|null $key
     * @param string|null $outputs
     * @param string|null $reused
     *
     * @param-out ?string $key
     * @param-out ?string $outputs
     * @param-out ?string $reused
     */
    private function runChecks(
        bool $force,
        bool $native,
        Runtime $runtime,
        string $directory,
        $log,
        array $files,
        ?string &$key,
        ?string &$outputs,
        ?string &$reused
    ): int {
        if (!$native && (is_link(self::POINTER) || (file_exists(self::POINTER) && !is_file(self::POINTER)))) {
            throw new RuntimeException('Build evidence pointer is not a checkout-owned file.');
        }
        if ($force) {
            $this->invalidate();
        }
        $planning = Command::run(['./bin/planning-check'], $log);
        if ($planning !== 0 || $this->signal !== 0) {
            Command::line($log, "Application checks did not run.\n");

            return $planning;
        }
        // Only scratch needed inside /app stays in the disposable checkout.
        $scratch = Storage::directory('var/cache/build/'.basename($directory));
        $home = Storage::directory($scratch.'/composer');
        // Composer may look in default repositories even for `prohibits php --locked`.
        Storage::write($home.'/config.json', '{"repositories":{"packagist.org":false}}'."\n");
        $phaseRoot = $native ? $runtime->root : '/app';
        $command = [...self::PHASE_ENV, 'COMPOSER_HOME='.$phaseRoot.'/'.$home,
            'COMPOSER_CACHE_DIR='.$phaseRoot.'/var/cache/composer', $native ? PHP_BINARY : 'php',
            'scripts/build-phases.php'];
        if ($native) {
            Command::line($log, "Native PHP; running fresh application checks without Docker or reuse.\n");
            $this->prepareOutputs();
            $status = $this->interrupted() ? 1 : Command::run([...$command, '--native'], $log);
            if ($status === 0) {
                $outputs = Source::outputs();
            }

            return $status;
        }
        $app = $runtime->app();
        Command::line(
            $log,
            sprintf("Compose project %s, app %s (started %s), image %s.\n", $runtime->project, ...array_values($app))
        );
        $proof = $scratch.'/mount';
        Storage::write($proof, random_bytes(32));
        $ready = Command::run($runtime->exec($app['id'], [...$command, '--preflight', $proof,
            Source::fileHash($proof)]), $log);
        if ($ready !== 0 || $this->interrupted()) {
            Command::line($log, "Application checks did not run; fix the preparation failure above.\n");

            return $ready;
        }
        $this->prepareOutputs();
        try {
            $key = Source::application($files, $app);
        } catch (Throwable $error) {
            Command::line($log, 'Application reuse unavailable: '.$error->getMessage()."\n");
        }
        $reused = !$force && $key !== null ? $this->reuse($key, dirname($directory), $log) : null;
        if ($reused !== null) {
            Command::line($log, 'Planning ran freshly; application evidence reused: '.$reused."/result.json\n");
            $status = 0;
        } else {
            $this->invalidate();
            $reason = $force ? 'Forced fresh application checks.' : 'No qualifying application evidence.';
            Command::line($log, $reason."\n");
            $check = $runtime->exec($app['id'], [...$command, '--run']);
            $status = $this->interrupted() ? 1 : Command::run($check, $log);
        }
        if ($status === 0 && !$this->interrupted()) {
            if ($runtime->app() !== $app || ($key !== null && Source::application($files, $app) !== $key)) {
                throw new RuntimeException('Prepared app identity or application inputs changed during verification.');
            }
            if ($reused === null) {
                $outputs = Source::outputs();
            }
        }

        return $status;
    }

    /**
     * Checks writable output directories before running application tools
     */
    private function prepareOutputs(): void
    {
        $writable = ['.runs/cache', 'var/cache', 'var/reports', 'writable/cache', 'writable/logs',
            'writable/fight-common-storage'];
        foreach ($writable as $path) {
            Storage::writableTree($path);
        }
    }

    /**
     * Checks whether an interruption was received during a native command
     */
    private function interrupted(): bool
    {
        return $this->signal !== 0;
    }

    /**
     * Matches a full-run result, log, inputs and artifacts before reuse
     *
     * @param string $key
     * @param string $evidence
     * @param resource $log
     */
    private function reuse(string $key, string $evidence, $log): ?string
    {
        if (!is_file(self::POINTER)) {
            return null;
        }
        try {
            $pointer = Storage::json(Storage::read(self::POINTER));
            $id = $pointer['run'] ?? '';
            if (!is_string($id) || !preg_match('~^[a-f0-9]{24}$~D', $id)) {
                throw new RuntimeException('Original evidence has an old or invalid locator.');
            }
            $run = $evidence.'/'.$id;
            if (
                is_link($run) || is_link($run.'/result.json') || is_link($run.'/build.log')
                || Source::fileHash($run.'/result.json') !== ($pointer['result'] ?? '')
            ) {
                throw new RuntimeException('Original evidence is missing or changed.');
            }
            $result = Storage::json(Storage::read($run.'/result.json'));
            if (
                ($result['exit'] ?? null) !== 0 || ($result['reused'] ?? null) !== null
                || ($result['application'] ?? null) !== $key
                || ($result['outputs'] ?? null) !== Source::outputs()
                || ($result['log'] ?? null) !== Source::fileHash($run.'/build.log')
            ) {
                throw new RuntimeException('Inputs, artifacts or original result no longer match.');
            }

            return $run;
        } catch (Throwable $error) {
            Command::line($log, 'Application cache miss: '.$error->getMessage()."\n");

            return null;
        }
    }

    /**
     * Removes only the checkout-local disposable evidence pointer
     */
    private function invalidate(): void
    {
        if (is_file(self::POINTER) && !unlink(self::POINTER)) {
            throw new RuntimeException('Cannot invalidate old application evidence.');
        }
    }
}
