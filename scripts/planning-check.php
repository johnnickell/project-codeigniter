<?php

declare(strict_types=1);

use Fight\Tooling\PlanningCommand;
use Tooling\Planning;

require __DIR__.'/host-provider.php';
require __DIR__.'/Tooling/Command.php';
require __DIR__.'/Tooling/Storage.php';
require __DIR__.'/Tooling/Planning.php';
require __DIR__.'/Tooling/PlanningViews.php';

try {
    // @phpstan-ignore class.notFound (Host-only API loaded by the managed launcher, not app Composer.)
    exit(PlanningCommand::validate(
        array_slice($argv ?? [], 1),
        (new Planning())->run(...),
        'Usage: ./bin/planning-check [--write]'
    ));
} catch (Throwable $error) {
    fwrite(STDERR, 'Planning validation incomplete: '.$error->getMessage()."\n");
    exit(1);
}
