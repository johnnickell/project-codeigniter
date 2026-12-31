<?php

declare(strict_types=1);

namespace App\Services;

use Config\FormValidation;
use Fight\Common\Adapter\Validation\PublicFormValidationFailed;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Validation\Exception\ValidationException;
use RuntimeException;

/**
 * Class FormMetadata
 *
 * @phpstan-type ExportedForm array{fields: array<string, array{rules: list<array{message: string}>}>}
 */
final class FormMetadata
{
    /**
     * Reads a named form from the checked, packaged export
     *
     * @return ExportedForm|null
     */
    public static function read(string $form): ?array
    {
        if (preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $form) !== 1) {
            return null;
        }
        $path = config(FormValidation::class)->directory.'/'.$form.'.validations.json';
        if (!is_file($path)) {
            return null;
        }
        $json = file_get_contents($path);
        if ($json === false) {
            throw new RuntimeException('Cannot read packaged form metadata.');
        }

        /** @var ExportedForm $metadata */
        $metadata = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return $metadata;
    }

    /**
     * Returns field errors only when every message is present in the packaged schema
     */
    public static function validationFailure(
        Validation $validation,
        ValidationException $failure
    ): PublicFormValidationFailed|InvalidInput {
        $schema = self::read($validation->formName() ?? '');
        $errors = $failure->getErrors();
        foreach ($errors as $field => $messages) {
            $approved = array_column($schema['fields'][$field]['rules'] ?? [], 'message');
            if (array_diff($messages, $approved) !== []) {
                return new InvalidInput();
            }
        }

        return $errors === [] ? new InvalidInput() : PublicFormValidationFailed::fromErrors($errors);
    }
}
