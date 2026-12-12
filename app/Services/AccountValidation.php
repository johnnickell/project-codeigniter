<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Class AccountValidation
 *
 * @phpstan-type Rule array{type: string, args: list<string>, message: string, depends_on: list<string>}
 * @phpstan-type Field array{client_field: string, rules: list<Rule>}
 */
final class AccountValidation
{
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
