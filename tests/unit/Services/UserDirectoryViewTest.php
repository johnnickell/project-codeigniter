<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\UserDirectoryView;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class UserDirectoryViewTest
 */
final class UserDirectoryViewTest extends TestCase
{
    public function test_users_use_reference_defaults_and_allow_explicit_ordering(): void
    {
        $defaults = UserDirectoryView::pagination('');
        self::assertSame([1, 25, ['Created' => Pagination::ASC]], [
            $defaults->page(), $defaults->perPage(), $defaults->orderings()
        ]);
        $explicit = UserDirectoryView::pagination('page=1000&per_page=100&sort=ID&order=desc');
        self::assertSame([1000, 100, ['ID' => Pagination::DESC]], [
            $explicit->page(), $explicit->perPage(), $explicit->orderings()
        ]);
    }

    #[DataProvider('unsupportedOptions')]
    public function test_users_reject_ambiguous_and_unsupported_options(string $query): void
    {
        $this->expectException(InvalidInput::class);
        UserDirectoryView::pagination($query);
    }

    /**
     * Supplies out-of-contract Users queries
     *
     * @return iterable<string, array{string}>
     */
    public static function unsupportedOptions(): iterable
    {
        yield 'duplicate page' => ['page=1&page=2'];
        yield 'unbounded page' => ['page=1001'];
        yield 'unbounded page size' => ['per_page=101'];
        yield 'noncanonical number' => ['page=01'];
        yield 'search' => ['search=x'];
        yield 'filter' => ['filter=active'];
        yield 'role sort' => ['sort=Name'];
        yield 'unsupported direction' => ['order=DESC'];
    }

    public function test_user_view_resolves_only_safe_fields_and_normalizes_the_wire_timestamps(): void
    {
        $id = UserId::generate();
        $roleId = RoleId::generate();
        $at = new DateTimeImmutable('2026-12-07T10:20:30.123456+03:00');
        $role = Role::reconstitute(
            $roleId,
            RoleName::fromString(Role::SUPER_ADMIN_NAME),
            [],
            true,
            $at,
            $at,
            RoleRevision::initial()
        );
        $roles = $this->createStub(RoleRepository::class);
        $roles->method('getById')->willReturn($role);
        $email = EmailAddress::fromString('Case@example.test');
        $view = new UserView($id, $email, UserState::ACTIVE, [$roleId], $at, $at);

        self::assertSame([
            'user_id'    => $id->toString(),
            'email'      => 'case@example.test',
            'state'      => 'active',
            'roles'      => [['name' => 'ROLE_SUPER_ADMIN', 'managed' => true]],
            'created_at' => '2026-12-07T07:20:30+00:00',
            'updated_at' => '2026-12-07T07:20:30+00:00'
        ], (new UserDirectoryView($roles))->present($view));
    }
}
