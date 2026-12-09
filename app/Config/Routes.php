<?php

declare(strict_types=1);

use App\Persistence\AccountPermissions;
use CodeIgniter\Router\RouteCollection;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\AdmissionMode;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\PermissionDeclaration;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index', ['as' => 'home']);

// Only these browser paths fall through to the account shell.
$routes->get('(account|activate|login)', 'AccountShell::index/$1');

$routes->get('api/v1/auth/csrf', 'AccountApi::csrf');
$routes->post('api/v1/auth/(activate|login|refresh|logout)', 'AccountApi::mutate/$1');
$routes->get('api/v1/validations/(:segment)', 'AccountApi::validation/$1');
$routes->get('api/v1/me', '\\App\\Controllers\\AccountApi::me', [
    'filter'                     => 'accountPermission',
    PermissionDeclaration::class => new PermissionDeclaration(
        AdmissionMode::PROTECTED,
        [PermissionName::fromString(AccountPermissions::READ_SELF)]
    )
]);
