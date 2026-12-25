<?php

declare(strict_types=1);

use Tooling\Build;
use Tooling\Command;
use Tooling\Planning;
use Tooling\Source;
use Tooling\VerificationScope;

require __DIR__.'/host-provider.php';
require __DIR__.'/Tooling/Command.php';
require __DIR__.'/Tooling/Storage.php';
require __DIR__.'/Tooling/Source.php';
require __DIR__.'/Tooling/Build.php';
require __DIR__.'/Tooling/Planning.php';
require __DIR__.'/Tooling/VerificationScope.php';

$arguments = array_slice($argv ?? [], 1);
$native = $arguments === ['--native'];
$select = count($arguments) === 3 && $arguments[0] === '--select';
if ($arguments !== [] && !$native && !$select) {
    fwrite(STDERR, "Usage: ./bin/build [--native | --select BASE HEAD]\n");
    exit(2);
}
try {
    umask(0077);
    putenv('GIT_OPTIONAL_LOCKS=0');
    putenv('GIT_NO_LAZY_FETCH=1');
    if (
        getenv('GIT_INDEX_FILE') !== false
        || trim(Command::capture(['git', 'rev-parse', '--show-toplevel'])) !== getcwd()
    ) {
        throw new RuntimeException('Use this checkout and its native Git index.');
    }
    if ($select) {
        $head = trim(Command::capture(['git', 'rev-parse', 'HEAD']));
        if ($head !== $arguments[2] || Command::capture(['git', 'status', '--porcelain']) !== '') {
            throw new RuntimeException('Hosted selection requires the clean, exact event checkout.');
        }
        $selection = VerificationScope::report($arguments[1], $head);
        if ($selection['comparison_base'] !== null && !VerificationScope::whitespace($selection)) {
            throw new RuntimeException('Hosted comparison whitespace check failed.');
        }
        echo json_encode($selection, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
        exit(0);
    }
    $before = Source::snapshot();
    if (!$native) {
        $selection = VerificationScope::report('refs/remotes/origin/develop');
        $json = json_encode($selection, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        echo 'Verification selection: '.$json."\n";
        if ($selection['planning_only'] === true) {
            echo "Planning-only comparison: application checks did not run.\n";
            if (!VerificationScope::whitespace($selection)) {
                throw new RuntimeException('Planning-only whitespace check failed.');
            }
            require __DIR__.'/Tooling/PlanningViews.php';
            $status = (new Planning())->run(false);
            if ($before !== Source::snapshot()) {
                throw new RuntimeException('Source/index changed during planning-only verification.');
            }
            exit($status);
        }
    }
    if (!extension_loaded('pcntl')) {
        throw new RuntimeException('Managed host PHP needs PCNTL for application build interruption handling.');
    }
    exit((new Build())->run($native, $before));
} catch (Throwable $error) {
    fwrite(STDERR, 'Build incomplete: '.$error->getMessage()."\n");
    exit(1);
}
