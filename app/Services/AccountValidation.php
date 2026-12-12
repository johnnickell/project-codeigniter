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
 * @phpstan-type Rule array{type: string, args: list<string>, message: string, depends_on: list<string>}
 * @phpstan-type Field array{client_field: string, rules: list<Rule>}
 * @phpstan-type PasswordInput array{form: 'password_reset_request', email: EmailAddress}
 *     |array{form: 'password_reset_completion', user: UserId, credential: string, password: string}
 *     |array{form: 'password_change', current: string, password: string}
 */
final class AccountValidation
{
    public const array RESET_REQUEST_RULES = [
        ['field' => 'email', 'label' => 'Email', 'rules' => 'required|type[string]|min_length[1]|max_length[254]']
    ];
    public const array RESET_COMPLETION_RULES = [
        [
            'field' => 'user_id',
            'label' => 'User',
            'rules' => 'required|type[string]|match[/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/]'
        ],
        [
            'field' => 'credential',
            'label' => 'Credential',
            'rules' => 'required|type[string]|match[/\A[0-9a-f]{64}\z/]'
        ],
        ...self::NEW_PASSWORD_RULES
    ];
    public const array CHANGE_RULES = [
        [
            'field' => 'current_password',
            'label' => 'Current password',
            'rules' => 'required|type[string]|min_length[1]|max_length[128]'
        ],
        ...self::NEW_PASSWORD_RULES
    ];

    private const array NEW_PASSWORD_RULES = [
        [
            'field' => 'password',
            'label' => 'Password',
            'rules' => 'required|type[string]|min_length[8]|max_length[128]'
        ],
        [
            'field' => 'password_confirmation',
            'label' => 'Password confirmation',
            'rules' => 'required|type[string]|same[password]'
        ]
    ];

    /**
     * Requires the baseline and permits extra length bounds on non-pattern fields
     */
    public static function assertPasswordRules(Validation $validation): void
    {
        $required = match ($validation->formName()) {
            'password_reset_request'    => self::RESET_REQUEST_RULES,
            'password_reset_completion' => self::RESET_COMPLETION_RULES,
            'password_change'           => self::CHANGE_RULES,
            default                     => throw new LogicException('Unsupported password form.')
        };
        $rules = $validation->rules();
        $byField = array_column($rules, 'rules', 'field');
        if (count($rules) !== count($required) || count($byField) !== count($required)) {
            throw new LogicException('Invalid password validation declaration.');
        }
        foreach ($required as $rule) {
            $baseline = $rule['rules'];
            $declared = $byField[$rule['field']] ?? '';
            if ($declared === $baseline) {
                continue;
            }
            // Common 1.5.3 can absorb a trailing rule into a match pattern.
            if (
                str_contains($baseline, 'match[') || !str_starts_with($declared, $baseline)
                || preg_match(
                    '/\A(?:\|(?:min|max)_length\[[0-9]{1,3}\])+\z/',
                    substr($declared, strlen($baseline))
                ) !== 1
            ) {
                throw new LogicException('Invalid password validation declaration.');
            }
        }
    }

    /**
     * Projects only the validation rules the published client can evaluate
     *
     * @return array{schema_version: int, form_name: string, fields: array<string, Field>, revision: string}|null
     */
    public static function schema(string $formName): ?array
    {
        $fields = match ($formName) {
            'login' => [
                'email'    => self::text('email', 'Email', 1, 254),
                'password' => self::text('password', 'Password', 1, 128)
            ],
            'invitation_activation', 'password_reset_completion' => self::newPasswordFields(),
            'password_reset_request' => ['email' => self::text('email', 'Email', 1, 254)],
            'password_change' => [
                'current_password' => self::text('currentPassword', 'Current password', 1, 128)
            ] + self::newPasswordFields(),
            default => null,
        };
        if ($fields === null) {
            return null;
        }

        $schema = ['schema_version' => 1, 'form_name' => $formName, 'fields' => $fields];

        return $schema + ['revision' => hash('sha256', json_encode($schema, JSON_THROW_ON_ERROR))];
    }

    /**
     * Validates bounded JSON against the selected password form and projects only use-case inputs
     *
     * @return array<string, mixed>
     *
     * @phpstan-return PasswordInput
     */
    public static function passwordInput(
        Validation $validation,
        #[SensitiveParameter] IncomingRequest $request
    ): array {
        return PasswordTrace::withoutArguments(static function () use ($validation, $request): array {
            $form = $validation->formName();
            $rules = $validation->rules();
            $body = AccountSessions::payload($request);
            if (array_diff_key($body, array_fill_keys(array_column($rules, 'field'), true)) !== []) {
                throw new InvalidInput();
            }
            try {
                (new ValidationService())->validate($body, $rules);
            } catch (ValidationException) {
                throw new InvalidInput();
            }

            return match ($form) {
                'password_reset_request'    => ['form' => $form, 'email' => self::resetEmail($body)],
                'password_reset_completion' => ['form' => $form] + self::resetInput($body),
                'password_change'           => ['form' => $form] + self::changeInput($body),
                default                     => throw new LogicException('Unsupported password form.')
            };
        });
    }

    /**
     * Checks and converts the submitted reset email
     *
     * @param array<string, mixed> $body
     */
    private static function resetEmail(#[SensitiveParameter] array $body): EmailAddress
    {
        $value = $body['email'] ?? null;
        if (!is_string($value) || strlen($value) > 254) {
            throw new InvalidInput();
        }
        try {
            return EmailAddress::fromString($value);
        } catch (DomainException) {
            throw new InvalidInput();
        }
    }

    /**
     * Checks the submitted reset credential and confirmed password
     *
     * @param array<string, mixed> $body
     *
     * @return array{user: UserId, credential: string, password: string}
     */
    private static function resetInput(#[SensitiveParameter] array $body): array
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
     * Checks both passwords for a signed-in change
     *
     * @param array<string, mixed> $body
     *
     * @return array{current: string, password: string}
     */
    private static function changeInput(#[SensitiveParameter] array $body): array
    {
        return [
            'current'  => self::password($body['current_password'] ?? null),
            'password' => self::password($body['password'] ?? null)
        ];
    }

    /**
     * Returns unchanged password bytes after rejecting embedded NUL bytes
     */
    private static function password(#[SensitiveParameter] mixed $password): string
    {
        if (!is_string($password) || str_contains($password, "\0")) {
            throw new InvalidInput();
        }

        return $password;
    }

    /**
     * Returns new-password fields without invitation credentials
     *
     * @return array<string, Field>
     */
    private static function newPasswordFields(): array
    {
        $confirmation = self::text('passwordConfirmation', 'Password confirmation', 8, 128);
        $confirmation['rules'][] = self::rule('Same', ['password'], 'The passwords must match.', ['password']);

        return [
            'password'              => self::text('password', 'Password', 8, 128),
            'password_confirmation' => $confirmation
        ];
    }

    /**
     * Defines a required string field with public length bounds
     *
     * @return Field
     */
    private static function text(string $clientField, string $label, int $min, int $max): array
    {
        return ['client_field' => $clientField, 'rules' => [
            self::rule('Required', [], "$label is required."),
            self::rule('Type', ['string'], "$label must be text."),
            self::rule('MinLength', [(string) $min], "$label must be at least $min characters."),
            self::rule('MaxLength', [(string) $max], "$label must be at most $max characters.")
        ]];
    }

    /**
     * Creates a rule for the published form decoder
     *
     * @param string       $type
     * @param string[]     $args
     * @param string       $message
     * @param string[]     $dependsOn
     *
     * @phpstan-param list<string> $args
     * @phpstan-param list<string> $dependsOn
     *
     * @return Rule
     */
    private static function rule(string $type, array $args, string $message, array $dependsOn = []): array
    {
        return ['type' => $type, 'args' => $args, 'message' => $message, 'depends_on' => $dependsOn];
    }
}
