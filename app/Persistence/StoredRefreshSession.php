<?php

declare(strict_types=1);

namespace App\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use RuntimeException;

/**
 * Class StoredRefreshSession
 */
final class StoredRefreshSession extends RefreshSession
{
    public const string INSTANT = 'Y-m-d\TH:i:s.u\Z';

    /**
     * Formats UTC instants with their full ordering precision
     */
    public static function instant(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format(self::INSTANT);
    }

    /**
     * Restores authoritative session state through the package constructor
     *
     * @param array<string, mixed> $row
     * @param string[]             $digests
     *
     * @phpstan-param list<string> $digests
     */
    public static function restore(array $row, array $digests): self
    {
        $digest = array_pop($digests);
        if ($digest === null || count($digests) !== self::integer($row['credential_position'])) {
            throw new RuntimeException('Incomplete account session digest history.');
        }
        $activity = self::readInstant($row['last_activity_at']);

        return new self(
            RefreshSessionId::fromString(self::text($row['id'])),
            UserId::fromString(self::text($row['user_id'])),
            $digest,
            $digests,
            self::readInstant($row['created_at']),
            $activity,
            $digests === [] ? null : $activity,
            self::readInstant($row['idle_expires_at']),
            self::readInstant($row['absolute_expires_at']),
            self::integer($row['authentication_version']),
            self::flag($row['remembered']),
            self::integer($row['revision']),
            self::flag($row['revoked'])
        );
    }

    /**
     * Reads a native nonnegative integer without coercing malformed or overflowing values
     */
    public static function integer(mixed $value): int
    {
        $number = is_string($value) && preg_match('/\A(?:0|[1-9][0-9]*)\z/', $value) === 1 ? (int) $value : $value;
        if (!is_int($number) || $number < 0 || (is_string($value) && (string) $number !== $value)) {
            throw new RuntimeException('Invalid stored account session number.');
        }

        return $number;
    }

    /**
     * Reads a native database string without type coercion
     */
    public static function text(mixed $value): string
    {
        if (!is_string($value)) {
            throw new RuntimeException('Invalid stored account session text.');
        }

        return $value;
    }

    /**
     * Reads a canonical persisted instant
     */
    public static function readInstant(mixed $value): DateTimeImmutable
    {
        $text = self::text($value);
        $at = DateTimeImmutable::createFromFormat('!'.self::INSTANT, $text, new DateTimeZone('UTC'));
        if ($at === false || self::instant($at) !== $text) {
            throw new RuntimeException('Invalid stored account session instant.');
        }

        return $at;
    }

    /**
     * Reads a stored Boolean without permitting other integers
     */
    private static function flag(mixed $value): bool
    {
        return match (self::integer($value)) {
            0 => false,
            1 => true,
            default => throw new RuntimeException('Invalid stored account session flag.'),
        };
    }
}
