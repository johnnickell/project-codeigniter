<?php

declare(strict_types=1);

namespace App\Services;

use Fight\AccessControl\Domain\AccessControl\User\Command\DisableUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\EnableUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\RestoreUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\InvalidInput;
use JsonException;
use stdClass;

/**
 * Class UserStatusIntent
 */
final class UserStatusIntent
{
    /**
     * Parses the canonical route identity before any directory lookup
     */
    public static function userId(string $id): UserId
    {
        if (preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/', $id) !== 1) {
            throw new InvalidInput();
        }

        return UserId::fromString($id);
    }

    /**
     * Maps only explicit confirmation and a supported restoration choice into a released command
     */
    public static function command(
        string $action,
        UserId $actor,
        UserId $target,
        string $json
    ): DisableUser|EnableUser|RestoreUser {
        if (strlen($json) > 128) {
            throw new InvalidInput();
        }
        try {
            $decoded = json_decode($json, false, 2, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidInput();
        }
        if (!$decoded instanceof stdClass) {
            throw new InvalidInput();
        }
        $body = get_object_vars($decoded);
        // The allowed field values contain no colons. Extra separators imply an ambiguous or unsupported body.
        if (
            ($body['confirm'] ?? null) !== true || count($body) !== ($action === 'restore' ? 2 : 1)
            || substr_count($json, ':') !== count($body)
        ) {
            throw new InvalidInput();
        }

        if ($action === 'restore') {
            $state = match ($body['restoration_state'] ?? null) {
                'active' => UserState::ACTIVE,
                'pending_activation' => UserState::PENDING_ACTIVATION,
                default => throw new InvalidInput()
            };

            return new RestoreUser($actor, $target, $state);
        }

        return match ($action) {
            'enable' => new EnableUser($actor, $target),
            'disable' => new DisableUser($actor, $target),
            default => throw new InvalidInput()
        };
    }
}
