<?php

declare(strict_types=1);

use Tooling\Command;
use Tooling\Runtime;
use Tooling\Storage;

require __DIR__.'/Tooling/Command.php';
require __DIR__.'/Tooling/Storage.php';
require __DIR__.'/Tooling/Runtime.php';

try {
    // @phpstan-ignore if.alwaysFalse (This command uses host PHP, not the prepared app's PHP.)
    if (version_compare(PHP_VERSION, '8.4.0', '<')) {
        throw new RuntimeException('Runtime tooling requires host PHP 8.4 or later.');
    }
    $root = getcwd();
    if ($root === false) {
        throw new RuntimeException('Cannot read the working directory.');
    }
    $runtime = new Runtime($root);
    $action = $argv[1] ?? '';
    $arguments = array_slice($argv ?? [], 2);
    if ($action === 'exec' && $arguments !== []) {
        exit(Command::run($runtime->exec($runtime->app()['id'], $arguments)));
    }
    if ($action === 'phpunit') {
        $lock = $runtime->checkoutLock();
        try {
            $status = Command::run($runtime->exec($runtime->app()['id'], [
                'env', 'XDEBUG_MODE=off', 'php', 'scripts/build-phases.php', '--focused', ...$arguments
            ]));
        } finally {
            fclose($lock);
        }
        exit($status);
    }
    if (
        !in_array($action, ['up', 'down'], true)
        || ($runtime->main === $root ? $arguments !== [] : $arguments !== ['--worktree', $root])
    ) {
        $usage = './bin/{up,down} --verification [--worktree "$PWD"]';
        throw new RuntimeException('Run '.$usage.' from the selected checkout.');
    }
    exit($runtime->prepare($action));
} catch (Throwable $error) {
    fwrite(STDERR, 'Runtime incomplete: '.$error->getMessage()."\n");
    exit(1);
}
