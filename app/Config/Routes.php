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
$routes->post('api/v1/auth/login', 'AccountApi::login');
$routes->post('api/v1/auth/activate', 'AccountApi::activate');
$routes->post('api/v1/auth/(refresh|logout)', 'AccountApi::mutate/$1');
$routes->get('api/v1/validations/(:segment)', 'FormValidations::show/$1');
$publicReset = new PermissionDeclaration(AdmissionMode::PUBLIC);
$routes->post('api/v1/auth/password-reset', 'Password\\RequestResetAction::handle', [
    'filter'                     => 'passwordAction:password_reset_request',
    PermissionDeclaration::class => $publicReset
]);
$routes->post('api/v1/auth/password-reset/complete', 'Password\\CompleteResetAction::handle', [
    'filter'                     => 'passwordAction:password_reset_completion',
    PermissionDeclaration::class => $publicReset
]);
$selfAccount = [
    'filter'                     => 'accountPermission',
    PermissionDeclaration::class => new PermissionDeclaration(
        AdmissionMode::PROTECTED,
        [PermissionName::fromString(AccountPermissions::READ_SELF)]
    )
];
$routes->get('api/v1/me', '\\App\\Controllers\\AccountApi::me', $selfAccount);
$routes->get('api/v1/me/sessions', '\\App\\Controllers\\AccountApi::ownedSessions', [
    'filter'                     => 'accountPermission:sessionPage',
    PermissionDeclaration::class => new PermissionDeclaration(
        AdmissionMode::PROTECTED,
        [PermissionName::fromString(AccountPermissions::READ_OWN_SESSIONS)]
    )
]);
$routes->delete('api/v1/me/sessions/(:segment)', '\\App\\Controllers\\AccountApi::revokeOwnedSession/$1', [
    'filter'                     => 'accountPermission',
    PermissionDeclaration::class => new PermissionDeclaration(
        AdmissionMode::PROTECTED,
        [PermissionName::fromString(AccountPermissions::DELETE_OWN_SESSIONS)]
    )
]);
$routes->post('api/v1/auth/password/change', 'Password\\ChangePasswordAction::handle', [
    'filter' => 'passwordAction:password_change,'.AccountPermissions::READ_SELF
]);

$routes->post('api/v1/invitations', '\\App\\Controllers\\InviteUserAction::handle', [
    'filter'                     => 'accountPermission',
    PermissionDeclaration::class => new PermissionDeclaration(
        AdmissionMode::PROTECTED,
        [PermissionName::fromString(AccountPermissions::INVITE_USERS)]
    )
]);

$directory = new PermissionDeclaration(
    AdmissionMode::PROTECTED,
    [PermissionName::fromString(AccountPermissions::READ_USERS)]
);
$routes->get('api/v1/users', '\\App\\Controllers\\UsersApi::index', [
    'filter' => 'accountPermission:usersPage', PermissionDeclaration::class => $directory
]);
$routes->get('api/v1/users/(:segment)', '\\App\\Controllers\\UsersApi::detail/$1', [
    'filter' => 'accountPermission', PermissionDeclaration::class => $directory
]);
$statusPermissions = [
    'enable'  => AccountPermissions::ENABLE_USERS,
    'disable' => AccountPermissions::DISABLE_USERS,
    'restore' => AccountPermissions::RESTORE_USERS
];
foreach ($statusPermissions as $operation => $permission) {
    $routes->post('api/v1/users/(:segment)/'.$operation, '\\App\\Controllers\\UsersApi::change/$1/'.$operation, [
        'filter'                     => 'accountPermission',
        PermissionDeclaration::class => new PermissionDeclaration(
            AdmissionMode::PROTECTED,
            [PermissionName::fromString($permission)]
        )
    ]);
}

// Keep last: explicit native GET routes win; React matches browser paths.
$routes->get('(:any)', 'AccountShell::index');
