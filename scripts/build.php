<?php

declare(strict_types=1);

use Tooling\Build;

require __DIR__.'/Tooling/Command.php';
require __DIR__.'/Tooling/Storage.php';
require __DIR__.'/Tooling/Runtime.php';
require __DIR__.'/Tooling/Source.php';
require __DIR__.'/Tooling/Build.php';

$arguments = array_slice($argv ?? [], 1);
if (!in_array($arguments, [[], ['--force'], ['--native']], true)) {
    fwrite(STDERR, "Usage: ./bin/build [--force | --native]\n");
    exit(2);
}
// @phpstan-ignore smaller.alwaysFalse (The host PHP version is independent of the analysed app runtime.)
if (PHP_VERSION_ID < 80400 || !extension_loaded('pcntl')) {
    fwrite(STDERR, "Build requires host PHP 8.4 or newer with PCNTL for interruption handling.\n");
    exit(1);
}
try {
    umask(0077);
    exit((new Build())->run($arguments === ['--force'], $arguments === ['--native']));
} catch (Throwable $error) {
    fwrite(STDERR, 'Build incomplete: '.$error->getMessage()."\n");
    exit(1);
}
