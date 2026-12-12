<?php

declare(strict_types=1);

use App\Persistence\AccountPermissions;
use CodeIgniter\Router\RouteCollection;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\AdmissionMode;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\PermissionDeclaration;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index', ['as' => 'home']);

$routes->get('api/v1/auth/csrf', 'AccountApi::csrf');
$routes->post('api/v1/auth/(activate|login|refresh|logout)', 'AccountApi::mutate/$1');
$routes->get('api/v1/validations/(:segment)', 'AccountApi::validation/$1');
$routes->post('api/v1/auth/password-reset', 'AccountPasswords::requestReset');
$routes->post('api/v1/auth/password-reset/complete', 'AccountPasswords::completeReset');
$selfAccount = [
    'filter'                     => 'accountPermission',
    PermissionDeclaration::class => new PermissionDeclaration(
        AdmissionMode::PROTECTED,
        [PermissionName::fromString(AccountPermissions::READ_SELF)]
    )
];
$routes->get('api/v1/me', '\\App\\Controllers\\AccountApi::me', $selfAccount);
$routes->post('api/v1/auth/password/change', '\\App\\Controllers\\AccountPasswords::changePassword', $selfAccount);

// Keep last: explicit native GET routes win; React matches browser paths.
$routes->get('(:any)', 'AccountShell::index');
