<?php

declare(strict_types=1);

namespace App\Services;

use Fight\Common\Adapter\Http\Error\SafeHttpMetadata;
use Fight\Common\Adapter\Http\Error\SafeHttpPresentation;
use Fight\Common\Adapter\Http\Error\SafeHttpProjector;
use Throwable;

/**
 * Class AccountErrorProjection
 */
final readonly class AccountErrorProjection implements SafeHttpProjector
{
    /**
     * Returns the required authentication challenge without exposing the failure
     */
    public function project(Throwable $failure, int $status): ?SafeHttpPresentation
    {
        return $status === 401 ? new SafeHttpPresentation(metadata: new SafeHttpMetadata(challenge: 'Bearer')) : null;
    }
}
