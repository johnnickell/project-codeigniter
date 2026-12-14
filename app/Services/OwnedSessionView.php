<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeZone;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Query\SessionView;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;

/**
 * Class OwnedSessionView
 */
final class OwnedSessionView
{
    /**
     * Validates bounded, unambiguous paging fields from the raw query
     */
    public static function pagination(string $query): Pagination
    {
        $values = [];
        if ($query !== '') {
            foreach (explode('&', $query, 3) as $pair) {
                if (
                    preg_match('/\A(page|per_page)=([1-9][0-9]{0,3})\z/', $pair, $parts) !== 1
                    || isset($values[$parts[1]])
                ) {
                    throw new InvalidInput();
                }
                $values[$parts[1]] = (int) $parts[2];
            }
        }
        $page = $values['page'] ?? 1;
        $perPage = $values['per_page'] ?? 25;
        if ($page > 1000 || $perPage > 100) {
            throw new InvalidInput();
        }

        return new Pagination($page, $perPage);
    }

    /**
     * Projects the released View without owner identifiers, credentials or audit details
     *
     * @param ResultSet $page
     *
     * @phpstan-param ResultSet<SessionView> $page
     *
     * @return array<string, mixed>
     */
    public static function present(ResultSet $page): array
    {
        $utc = new DateTimeZone('UTC');
        $data = $page->toArray();
        $data['records'] = array_map(static fn(SessionView $session): array => [
            'session_id'          => $session->getSessionId()->toString(),
            'browser_family'      => 'Unknown',
            'device_class'        => 'unknown',
            'created_at'          => $session->getCreatedAt()->setTimezone($utc)->format(DATE_ATOM),
            'last_activity_at'    => $session->getLastActivityAt()->setTimezone($utc)->format(DATE_ATOM),
            'idle_expires_at'     => $session->getIdleExpiresAt()->setTimezone($utc)->format(DATE_ATOM),
            'absolute_expires_at' => $session->getAbsoluteExpiresAt()->setTimezone($utc)->format(DATE_ATOM),
            'remembered'          => $session->isRemembered(),
            'current'             => $session->isCurrent()
        ], $data['records']);

        return $data;
    }
}
