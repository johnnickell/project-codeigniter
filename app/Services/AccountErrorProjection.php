<?php

declare(strict_types=1);

namespace App\Services;

use Fight\Common\Adapter\Http\Error\SafeHttpMetadata;
use Fight\Common\Adapter\Http\Error\SafeHttpPresentation;
use Fight\Common\Adapter\Http\Error\SafeHttpProjector;
use Fight\Common\Adapter\Validation\PublicFormValidationFailed;
use Throwable;

/**
 * Class AccountErrorProjection
 */
final readonly class AccountErrorProjection implements SafeHttpProjector
{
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
