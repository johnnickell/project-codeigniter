<?php

declare(strict_types=1);

use Tooling\Command;
use Tooling\Storage;

require __DIR__.'/Tooling/Command.php';
require __DIR__.'/Tooling/Storage.php';

$operation = $argv[1] ?? '';
$native = $operation === '--native';
$root = getcwd();
$remove = ['rm', '-rf', PHP_OS_FAMILY === 'Darwin' ? '-x' : '--one-file-system', '--'];
$lock = null;
$stage = null;
$status = 1;
try {
    if ($root === false || (!$native && $root !== '/app')) {
        throw new RuntimeException('Verification phases require the native checkout or the prepared /app service.');
    }
    $lock = Storage::lock(Storage::directory('var/cache/build').'/container.lock');
    if ($operation === '--run') {
        $proof = $argv[2] ?? '';
        if (
            !preg_match('~^var/cache/build/[a-f0-9]{24}/mount$~D', $proof)
            || !hash_equals($argv[3] ?? '', hash('sha256', Storage::read($proof)))
        ) {
            throw new RuntimeException('The running app cannot read the verification checkout marker.');
        }
        if (phpversion('xdebug') !== '3.5.0' || !is_executable('/usr/bin/composer')) {
            $guide = 'docs/engineering/LOCAL_TOOLING.md#rebuild-a-rejected-app';
            throw new RuntimeException(
                'Expected Composer and Xdebug 3.5.0. See '.$guide.' to update the selected app image.'
            );
        }
    } elseif ($native) {
        $guide = 'docs/engineering/LOCAL_TOOLING.md#prepare-php-for-native-ci';
        foreach (['xdebug', 'sqlite3'] as $extension) {
            if (!extension_loaded($extension)) {
                throw new RuntimeException('Native PHP needs '.$extension.'; see '.$guide.'.');
            }
        }
        try {
            $composer = Command::capture(['composer', '--version', '--no-interaction']);
        } catch (RuntimeException $error) {
            throw new RuntimeException('Native PHP needs Composer 2 on PATH; see '.$guide.'.', previous: $error);
        }
        if (!str_starts_with($composer, 'Composer version 2.')) {
            throw new RuntimeException('Native PHP needs Composer 2 on PATH; see '.$guide.'.');
        }
    }
    if ($operation === '--run' || $native) {
        foreach (['autoload.php', 'bin/phpcs', 'bin/phpstan', 'bin/deptrac', 'bin/rector', 'bin/phpunit'] as $tool) {
            if (!is_readable('vendor/'.$tool)) {
                $composer = $native ? 'composer' : './bin/composer';
                throw new RuntimeException(sprintf(
                    'Missing vendor/%s; run %s install --no-interaction --prefer-dist --no-progress before the gate.',
                    $tool,
                    $composer
                ));
            }
        }
        printf(
            "Prepared tools: PHP %s, Xdebug %s, Composer, PHPCS, PHPStan, Deptrac, Rector and PHPUnit.\n",
            PHP_VERSION,
            phpversion('xdebug')
        );
    }
    if ($operation === '--focused') {
        $status = Command::run([PHP_BINARY, 'vendor/bin/phpunit', '--no-coverage', ...array_slice($argv ?? [], 2)]);
    } elseif ($operation === '--run' || $native) {
        Storage::directory('var/reports');
        $cache = Storage::directory('var/cache');
        $stage = Storage::directory($cache.'/coverage.'.bin2hex(random_bytes(12)));
        $production = [
            'CI_ENVIRONMENT=production',
            'fightcommon_jwtSecret='.str_repeat('a', 64),
            'fightcommon_mercureUrl=https://mercure.example.test/.well-known/mercure',
            'fightcommon_mercureJwt=header.payload.signature',
            'fightcommon_twilioAccountSid=AC'.str_repeat('0', 32),
            'fightcommon_twilioAuthToken=test-auth-token'
        ];
        $deptrac = ['--cache-file=.runs/cache/deptrac.cache'];
        $stan = ['analyse', '--no-progress', '--memory-limit=512M'];
        $rector = ['process', '--dry-run', '--no-progress-bar'];
        $phases = [
            'Composer manifest and lock'   => [PHP_BINARY, 'scripts/validate-composer.php'],
            'Installed platform'           => ['composer', 'check-platform-reqs', '--no-interaction'],
            'Composer runtime policy'      => [PHP_BINARY, 'scripts/verify-composer-runtime-policy.php'],
            'Governance'                   => [PHP_BINARY, 'scripts/governance-check.php'],
            'PHP syntax, types and paths'  => [PHP_BINARY, 'scripts/check-php.php'],
            'Fight Common style'           => [PHP_BINARY, 'vendor/bin/phpcs', '-s'],
            'PHPStan'                      => [PHP_BINARY, 'vendor/bin/phpstan', ...$stan],
            'Deptrac dependencies'         => [PHP_BINARY, 'vendor/bin/deptrac', 'analyse', '--no-progress',
                '--report-uncovered', '--fail-on-uncovered', ...$deptrac],
            'Deptrac unassigned tokens'    => [PHP_BINARY, 'vendor/bin/deptrac', 'debug:unassigned', ...$deptrac],
            'Rector dry-run'               => [PHP_BINARY, 'vendor/bin/rector', ...$rector],
            'Packaged form metadata'       => [PHP_BINARY, 'spark', 'account:validation', 'check'],
            'Complete suite with coverage' => ['env', 'XDEBUG_MODE=coverage', PHP_BINARY, 'vendor/bin/phpunit',
                '--configuration', 'phpunit.dist.xml', '--coverage-php', $stage.'/coverage.php',
                '--log-junit', $stage.'/junit.xml'],
            'Coverage attribution'         => [PHP_BINARY, 'scripts/report-coverage.php', $stage],
            'Safe production profile'      => [PHP_BINARY, 'scripts/verify-production-profile.php'],
            'Public package contract'      => [PHP_BINARY, 'scripts/public-contract-check.php']
        ];
        $total = count($phases);
        $number = 0;
        foreach ($phases as $phase => $command) {
            printf("\n[%d/%d] %s\n", ++$number, $total, $phase);
            if ($phase === 'Safe production profile') {
                foreach ($production as $entry) {
                    putenv($entry);
                }
            }
            try {
                $status = Command::run($command, STDOUT);
            } finally {
                if ($phase === 'Safe production profile') {
                    foreach ($production as $entry) {
                        putenv(explode('=', $entry, 2)[0]);
                    }
                }
            }
            if ($status !== 0) {
                printf("Stopped at %s; %d later application checks did not run.\n", $phase, $total - $number);
                break;
            }
        }
        if ($status === 0) {
            $reports = Storage::directory('var/reports');
            $previous = $reports.'/coverage';
            if (is_link($previous)) {
                throw new RuntimeException('Coverage output must not be redirected.');
            }
            $status = Command::run([...$remove, $previous], STDOUT);
            if ($status === 0 && !rename($stage, $previous)) {
                throw new RuntimeException('Could not move fresh coverage into '.$previous);
            }
            if ($status === 0) {
                $stage = null;
                fwrite(STDOUT, "Coverage reports: var/reports/coverage\n");
            }
        }
    } else {
        throw new RuntimeException('Unknown internal verification operation.');
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Application verification incomplete: '.$error->getMessage()."\n");
    $status = 1;
} finally {
    if ($stage !== null && !is_link($stage) && realpath($stage) === $root.'/'.$stage) {
        $cleanup = Command::run([...$remove, $stage], STDOUT);
        $status = $status === 0 ? $cleanup : $status;
    }
    if (is_resource($lock)) {
        fclose($lock);
    }
}
exit($status);
