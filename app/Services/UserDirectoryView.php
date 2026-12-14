<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeZone;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Domain\Repository\Pagination;
use LogicException;

/**
 * Class UserDirectoryView
 */
final readonly class UserDirectoryView
{
    /**
     * Constructs UserDirectoryView
     */
    public function __construct(private RoleRepository $roles)
    {
    }

    /**
     * Validates the complete raw Users-list query before selecting a page
     */
    public static function pagination(string $query): Pagination
    {
        $values = [];
        if ($query !== '') {
            foreach (explode('&', $query, 5) as $pair) {
                if (
                    preg_match('/\A(page|per_page|sort|order)=([a-zA-Z0-9]{1,7})\z/', $pair, $parts) !== 1
                    || isset($values[$parts[1]])
                ) {
                    throw new InvalidInput();
                }
                $values[$parts[1]] = $parts[2];
            }
        }
        $page = $values['page'] ?? '1';
        $perPage = $values['per_page'] ?? '25';
        $sort = $values['sort'] ?? 'Created';
        $order = $values['order'] ?? 'asc';
        if (
            preg_match('/\A[1-9][0-9]{0,3}\z/', $page) !== 1 || (int) $page > 1000
            || preg_match('/\A[1-9][0-9]{0,2}\z/', $perPage) !== 1 || (int) $perPage > 100
            || !in_array($sort, ['ID', 'Created'], true) || !in_array($order, ['asc', 'desc'], true)
        ) {
            throw new InvalidInput();
        }

        return Pagination::strict((int) $page, (int) $perPage, [$sort => $order]);
    }

    /**
     * Projects only the fields accepted by the published directory client
     *
     * @return array<string, mixed>
     */
    public function present(UserView $view): array
    {
        $roles = [];
        foreach ($view->getRoleIds() as $id) {
            $role = $this->roles->getById($id);
            if ($role === null || !$role->getId()->equals($id)) {
                throw new LogicException('A directory role reference is unavailable.');
            }
            $roles[$role->getName()->toString()] = $role->isManaged();
        }
        ksort($roles, SORT_STRING);
        $utc = new DateTimeZone('UTC');

        return [
            'user_id'    => $view->getUserId()->toString(),
            'email'      => $view->getEmail()->canonical(),
            'state'      => $view->getState()->value,
            'roles'      => array_map(static fn(string $name, bool $managed): array => [
                'name' => $name, 'managed' => $managed
            ], array_keys($roles), array_values($roles)),
            'created_at' => $view->getCreatedAt()->setTimezone($utc)->format(DATE_ATOM),
            'updated_at' => $view->getUpdatedAt()->setTimezone($utc)->format(DATE_ATOM)
        ];
    }
}
