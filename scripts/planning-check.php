<?php

declare(strict_types=1);

use Tooling\Planning;

require __DIR__.'/Tooling/Command.php';
require __DIR__.'/Tooling/Storage.php';
require __DIR__.'/Tooling/Planning.php';
require __DIR__.'/Tooling/PlanningViews.php';

$arguments = array_slice($argv ?? [], 1);
if (in_array($arguments, [['-h'], ['--help']], true)) {
    fwrite(STDOUT, "Usage: ./bin/planning-check [--write]\n");
    fwrite(STDOUT, "Validate planning offline; --write closes eligible parents and refreshes views.\n");
    exit(0);
}
if (!in_array($arguments, [[], ['--write']], true)) {
    fwrite(STDERR, "Usage: ./bin/planning-check [--write]\n");
    exit(2);
}
try {
    // @phpstan-ignore if.alwaysFalse (Planning uses host PHP, not the prepared app's PHP.)
    if (version_compare(PHP_VERSION, '8.4.0', '<')) {
        throw new RuntimeException('Planning validation requires host PHP 8.4 or later.');
    }
    exit((new Planning())->run($arguments === ['--write']));
} catch (Throwable $error) {
    fwrite(STDERR, 'Planning validation incomplete: '.$error->getMessage()."\n");
    exit(1);
}
