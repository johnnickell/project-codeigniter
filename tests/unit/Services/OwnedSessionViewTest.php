<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\OwnedSessionView;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Query\SessionView;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Repository\ResultSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class OwnedSessionViewTest
 */
final class OwnedSessionViewTest extends TestCase
{
    public function test_page_uses_default_and_bounded_client_values(): void
    {
        $defaults = OwnedSessionView::pagination('');
        $bounds = OwnedSessionView::pagination('per_page=100&page=1000');

        self::assertSame([1, 25], [$defaults->page(), $defaults->perPage()]);
        self::assertSame([1000, 100], [$bounds->page(), $bounds->perPage()]);
    }

    #[DataProvider('invalidPages')]
    public function test_invalid_paging_is_rejected(string $query): void
    {
        $this->expectException(InvalidInput::class);

        OwnedSessionView::pagination($query);
    }

    /**
     * Supplies invalid paging fields
     *
     * @return iterable<string, array{string}>
     */
    public static function invalidPages(): iterable
    {
        yield 'zero' => ['page=0'];
        yield 'page overflow' => ['page=1001'];
        yield 'size overflow' => ['per_page=101'];
        yield 'duplicate' => ['page=1&page=2'];
        yield 'array' => ['page[]=1'];
        yield 'unsupported scope' => ['user_id=other'];
    }

    public function test_wire_projection_keeps_only_safe_fields_and_formats_utc_seconds(): void
    {
        $created = new DateTimeImmutable('2026-01-01 09:30:00.012345+02:00');
        $id = RefreshSessionId::generate();
        $session = new SessionView(
            $id,
            UserId::generate(),
            $created,
            $created->modify('+20 minutes'),
            $created->modify('+1 hour'),
            $created->modify('+2 hours'),
            true,
            true
        );
        $rows = ArrayList::of(SessionView::class)->replace([$session]);

        self::assertSame([
            'page'          => 1,
            'per_page'      => 1,
            'total_pages'   => 2,
            'total_records' => 2,
            'records'       => [[
                'session_id'          => $id->toString(),
                'browser_family'      => 'Unknown',
                'device_class'        => 'unknown',
                'created_at'          => '2026-01-01T07:30:00+00:00',
                'last_activity_at'    => '2026-01-01T07:50:00+00:00',
                'idle_expires_at'     => '2026-01-01T08:30:00+00:00',
                'absolute_expires_at' => '2026-01-01T09:30:00+00:00',
                'remembered'          => true,
                'current'             => true
            ]]
        ], OwnedSessionView::present(ResultSet::strict(1, 1, 2, $rows)));
    }
}
