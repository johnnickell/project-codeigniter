<?php

declare(strict_types=1);

$provider = getenv('FIGHT_PHP_TOOLING');
if ($provider === false || $provider === '') {
    throw new RuntimeException('Run the project wrapper with Agent OS managed PHP tooling.');
}
require_once $provider.'/bootstrap.php';
