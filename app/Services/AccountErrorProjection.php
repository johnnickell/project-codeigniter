<?php

declare(strict_types=1);

namespace App\Services;

use Fight\Common\Adapter\Http\Error\SafeHttpMetadata;
use Fight\Common\Adapter\Http\Error\SafeHttpPresentation;
use Fight\Common\Adapter\Http\Error\SafeHttpProjector;
use Fight\Common\Adapter\Validation\PublicFormValidationFailed;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Throwable;

/**
 * Class AccountErrorProjection
 */
final readonly class AccountErrorProjection implements SafeHttpProjector
{
    /**
     * Returns field errors only when every message is present in the packaged schema
     */
    public static function validationFailure(
        Validation $validation,
        ValidationException $failure
    ): PublicFormValidationFailed|InvalidInput {
        $schema = AccountReads::formMetadata($validation->formName() ?? '');
        $errors = $failure->getErrors();
        foreach ($errors as $field => $messages) {
            $approved = array_column($schema['fields'][$field]['rules'] ?? [], 'message');
            if (array_diff($messages, $approved) !== []) {
                return new InvalidInput();
            }
        }

        return $errors === [] ? new InvalidInput() : PublicFormValidationFailed::fromErrors($errors);
    }

    /**
     * Returns an authentication challenge or approved field messages
     */
    public function project(Throwable $failure, int $status): ?SafeHttpPresentation
    {
        if ($failure instanceof PublicFormValidationFailed) {
            $fields = [];
            foreach ($failure->getErrors() as $field => $messages) {
                $fields['body.'.$field] = $messages;
            }

            return new SafeHttpPresentation(data: ['fields' => $fields]);
        }

        return $status === 401 ? new SafeHttpPresentation(metadata: new SafeHttpMetadata(challenge: 'Bearer')) : null;
    }
}
