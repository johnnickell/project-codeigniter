<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\HTTP\IncomingRequest;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Application\Validation\ValidationService;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;
use SensitiveParameter;

/**
 * Class AccountValidation
 *
 * @phpstan-type PasswordInput array{form: 'password_reset_request', email: EmailAddress}
 *     |array{form: 'password_reset_completion', user: UserId, credential: string, password: string}
 *     |array{form: 'password_change', current: string, password: string}
 */
final class AccountValidation
{
    /**
     * Validates the decoded form against its declaration
     *
     * @phpstan-param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    public static function declaredInput(Validation $validation, #[SensitiveParameter] array $body): array
    {
        try {
            return (new ValidationService())->validateDeclared($body, $validation)->toArray();
        } catch (ValidationException $failure) {
            throw FormMetadata::validationFailure($validation, $failure);
        }
    }

    /**
     * Projects the matched password form to its use-case inputs
     *
     * @return PasswordInput
     */
    public static function passwordInput(Validation $validation, #[SensitiveParameter] IncomingRequest $request): array
    {
        return PasswordTrace::withoutArguments(static function () use ($validation, $request): array {
            $form = $validation->formName();
            $body = self::declaredInput($validation, AccountSessions::payload($request));

            return match ($form) {
                'password_reset_request'    => ['form' => $form, 'email' => self::declaredEmail($body)],
                'password_reset_completion' => ['form' => $form] + self::credentialInput($body),
                'password_change'           => [
                    'form'     => $form,
                    'current'  => self::password($body['current_password'] ?? null),
                    'password' => self::password($body['password'] ?? null)
                ],
                default => throw new LogicException('Unsupported password form.')
            };
        });
    }

    /**
     * Returns unchanged password bytes after rejecting embedded NUL bytes
     */
    public static function password(#[SensitiveParameter] mixed $password): string
    {
        if (!is_string($password) || str_contains($password, "\0")) {
            throw new InvalidInput();
        }

        return $password;
    }

    /**
     * Enforces the email byte limit in addition to the exported character limit
     */
    public static function email(#[SensitiveParameter] mixed $email): string
    {
        if (!is_string($email) || strlen($email) > 254) {
            throw new InvalidInput();
        }

        return $email;
    }

    /**
     * Returns the checked user, credential and password for activation or reset
     *
     * @param array<string, mixed> $body
     *
     * @return array{user: UserId, credential: string, password: string}
     */
    public static function credentialInput(#[SensitiveParameter] array $body): array
    {
        $id = $body['user_id'] ?? null;
        $credential = $body['credential'] ?? null;
        if (!is_string($id) || !is_string($credential)) {
            throw new InvalidInput();
        }

        return [
            'user'       => UserId::fromString($id),
            'credential' => $credential,
            'password'   => self::password($body['password'] ?? null)
        ];
    }

    /**
     * Converts a validated form email to the package value
     *
     * @param array<string, mixed> $body
     */
    public static function declaredEmail(#[SensitiveParameter] array $body): EmailAddress
    {
        try {
            return EmailAddress::fromString(self::email($body['email'] ?? null));
        } catch (DomainException) {
            throw new InvalidInput();
        }
    }
}
