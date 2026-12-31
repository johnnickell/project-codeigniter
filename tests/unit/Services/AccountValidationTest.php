<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Controllers\Password\ChangePasswordAction;
use App\Controllers\Password\CompleteResetAction;
use App\Services\AccountValidation;
use CodeIgniter\HTTP\Header;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use Config\App;
use Fight\Common\Adapter\Validation\PublicFormValidationFailed;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\InvalidInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Class AccountValidationTest
 */
final class AccountValidationTest extends TestCase
{
    public function test_input_must_satisfy_the_declared_rules(): void
    {
        $validation = new Validation('password_reset_request', [[
            'field' => 'email',
            'label' => 'Email',
            'rules' => 'required|type[string]|min_length[1]|max_length[254]|max_length[12]'
        ]]);
        $this->expectException(InvalidInput::class);
        AccountValidation::passwordInput($validation, $this->request(['email' => 'synthetic@example.test']));
    }

    public function test_password_input_suppresses_exception_arguments_only_during_validation(): void
    {
        $request = $this->createMock(IncomingRequest::class);
        $request->method('header')->with('Content-Type')->willReturn(new Header('Content-Type', 'application/json'));
        $request->expects($this->once())->method('getBody')->willReturnCallback(static function (): string {
            self::assertTrue((bool) ini_get('zend.exception_ignore_args'));

            return '{"email":"synthetic@example.test"}';
        });
        $validation = new Validation('password_reset_request', [[
            'field' => 'email', 'label' => 'Email', 'rules' => 'required|type[string]'
        ]]);
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            AccountValidation::passwordInput($validation, $request);

            self::assertFalse((bool) ini_get('zend.exception_ignore_args'));
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }

    public function test_reset_input_projects_only_the_typed_user_and_unmodified_use_case_inputs(): void
    {
        $user = '14ea1418-3f21-4957-aa25-edade998a3ee';
        $credential = str_repeat('c', 64);
        $password = '  synthetic passphrase と  ';
        $request = $this->request([
            'user_id'               => $user,
            'credential'            => $credential,
            'password'              => $password,
            'password_confirmation' => $password
        ]);

        $input = AccountValidation::passwordInput($this->declaration(CompleteResetAction::class), $request);

        self::assertSame('password_reset_completion', $input['form']);
        self::assertSame([$user, $credential, $password], [
            $input['user']->toString(), $input['credential'], $input['password']
        ]);
        self::assertArrayNotHasKey('password_confirmation', $input);
    }

    public function test_signed_in_change_preserves_current_and_confirmed_password_bytes(): void
    {
        $password = '  synthetic passphrase と  ';
        $request = $this->request([
            'current_password'      => ' x ',
            'password'              => $password,
            'password_confirmation' => $password
        ]);

        $input = AccountValidation::passwordInput($this->declaration(ChangePasswordAction::class), $request);

        self::assertSame(['form' => 'password_change', 'current' => ' x ', 'password' => $password], $input);
    }

    /**
     * @return iterable<string, array{string, class-string<InvalidInput|PublicFormValidationFailed>}>
     */
    public static function invalidCurrentPasswords(): iterable
    {
        yield 'contains NUL' => ["synthetic\0value", InvalidInput::class];
        yield 'empty' => ['', PublicFormValidationFailed::class];
        yield 'too many characters' => [str_repeat('と', 129), PublicFormValidationFailed::class];
    }

    /**
     * @phpstan-param class-string<InvalidInput|PublicFormValidationFailed> $failure
     */
    #[DataProvider('invalidCurrentPasswords')]
    public function test_signed_in_change_rejects_an_invalid_current_password(string $current, string $failure): void
    {
        $request = $this->request([
            'current_password'      => $current,
            'password'              => 'synthetic replacement',
            'password_confirmation' => 'synthetic replacement'
        ]);
        $this->expectException($failure);

        AccountValidation::passwordInput($this->declaration(ChangePasswordAction::class), $request);
    }

    /**
     * Reads the validation declaration on the routed action
     */
    private function declaration(string $action): Validation
    {
        return (new ReflectionMethod($action, 'handle'))->getAttributes(Validation::class)[0]->newInstance();
    }

    /**
     * Creates a native JSON request with synthetic input
     *
     * @param array<string, string> $input
     */
    private function request(array $input): IncomingRequest
    {
        $config = new App();
        $request = new IncomingRequest(
            $config,
            new SiteURI($config, 'api/v1/auth/password/change'),
            json_encode($input, JSON_THROW_ON_ERROR),
            new UserAgent()
        );
        $request->setHeader('Content-Type', 'application/json');

        return $request;
    }
}
