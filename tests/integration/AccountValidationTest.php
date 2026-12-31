<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Controllers\Password\ChangePasswordAction;
use App\Services\AccountValidation;
use CodeIgniter\HTTP\Header;
use CodeIgniter\HTTP\IncomingRequest;
use Fight\Common\Adapter\Validation\PublicFormValidationFailed;
use Fight\Common\Application\Attribute\Validation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Class AccountValidationTest
 */
final class AccountValidationTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCurrentPasswords(): iterable
    {
        yield 'empty' => [''];
        yield 'too many characters' => [str_repeat('と', 129)];
    }

    #[DataProvider('invalidCurrentPasswords')]
    public function test_invalid_current_password_uses_packaged_field_feedback(string $current): void
    {
        $action = new ReflectionMethod(ChangePasswordAction::class, 'handle');
        $validation = $action->getAttributes(Validation::class)[0]->newInstance();
        $request = $this->createStub(IncomingRequest::class);
        $request->method('header')->willReturn(new Header('Content-Type', 'application/json'));
        $request->method('getBody')->willReturn(json_encode([
            'current_password'      => $current,
            'password'              => 'synthetic replacement',
            'password_confirmation' => 'synthetic replacement'
        ], JSON_THROW_ON_ERROR));
        $this->expectException(PublicFormValidationFailed::class);

        AccountValidation::passwordInput($validation, $request);
    }
}
