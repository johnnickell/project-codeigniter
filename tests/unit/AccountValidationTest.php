<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AccountValidation;
use PHPUnit\Framework\TestCase;

/**
 * Class AccountValidationTest
 */
final class AccountValidationTest extends TestCase
{
    public function test_login_projection_has_only_the_email_and_password_fields(): void
    {
        $schema = AccountValidation::schema('login');

        self::assertNotNull($schema);
        self::assertSame(['email', 'password'], array_keys($schema['fields']));
        $rules = array_column($schema['fields']['email']['rules'], 'args', 'type');
        self::assertSame(['254'], $rules['MaxLength']);
    }

    public function test_activation_confirmation_depends_on_the_published_password_field(): void
    {
        $schema = AccountValidation::schema('invitation_activation');

        self::assertNotNull($schema);
        $rules = array_column($schema['fields']['password_confirmation']['rules'], null, 'type');
        self::assertSame(['password'], $rules['Same']['args']);
        self::assertSame([$schema['fields']['password']['client_field']], $rules['Same']['depends_on']);
    }

    public function test_recovery_forms_publish_only_the_visible_fields(): void
    {
        $request = AccountValidation::schema('password_reset_request');
        $completion = AccountValidation::schema('password_reset_completion');
        $change = AccountValidation::schema('password_change');

        self::assertNotNull($request);
        self::assertNotNull($completion);
        self::assertNotNull($change);
        self::assertSame(['email'], array_keys($request['fields']));
        self::assertSame(['password', 'password_confirmation'], array_keys($completion['fields']));
        self::assertSame(['current_password', 'password', 'password_confirmation'], array_keys($change['fields']));
        self::assertSame('currentPassword', $change['fields']['current_password']['client_field']);
        self::assertNull(AccountValidation::schema('email_change'));
    }
}
