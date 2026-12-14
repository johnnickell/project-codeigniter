<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\UserStatusIntent;
use Fight\AccessControl\Domain\AccessControl\User\Command\DisableUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\EnableUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\RestoreUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\InvalidInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class UserStatusIntentTest
 */
final class UserStatusIntentTest extends TestCase
{
    public function test_enable_and_disable_bind_the_admitted_actor_and_target(): void
    {
        $actor = UserId::generate();
        $target = UserStatusIntent::userId(UserId::generate()->toString());

        $enable = UserStatusIntent::command('enable', $actor, $target, '{"confirm":true}');
        $disable = UserStatusIntent::command('disable', $actor, $target, '{"confirm":true}');
        self::assertInstanceOf(EnableUser::class, $enable);
        self::assertSame([$actor, $target], [$enable->getActorId(), $enable->getUserId()]);
        self::assertInstanceOf(DisableUser::class, $disable);
        self::assertSame([$actor, $target], [$disable->getActorId(), $disable->getUserId()]);
    }

    public function test_restore_maps_two_distinct_intents(): void
    {
        $actor = UserId::generate();
        $target = UserId::generate();
        $activeBody = '{"restoration_state":"active","confirm":true}';
        $pendingBody = '{"confirm":true,"restoration_state":"pending_activation"}';
        $active = UserStatusIntent::command('restore', $actor, $target, $activeBody);
        $pending = UserStatusIntent::command('restore', $actor, $target, $pendingBody);

        self::assertInstanceOf(RestoreUser::class, $active);
        self::assertSame(UserState::ACTIVE, $active->getRestorationState());
        self::assertInstanceOf(RestoreUser::class, $pending);
        self::assertSame(UserState::PENDING_ACTIVATION, $pending->getRestorationState());
    }

    #[DataProvider('invalidIntents')]
    public function test_unconfirmed_or_ambiguous_intent_is_rejected(string $action, string $json): void
    {
        $this->expectException(InvalidInput::class);
        UserStatusIntent::command($action, UserId::generate(), UserId::generate(), $json);
    }

    /**
     * Supplies input that must never become a command
     *
     * @return iterable<string, array{string, string}>
     */
    public static function invalidIntents(): iterable
    {
        yield 'unconfirmed' => ['enable', '{"confirm":false}'];
        yield 'ambiguous' => ['disable', '{"confirm":false,"confirm":true}'];
        yield 'unsupported restore' => ['restore', '{"confirm":true,"restoration_state":"disabled"}'];
        yield 'missing restore choice' => ['restore', '{"confirm":true}'];
        yield 'unknown mutation' => ['delete', '{"confirm":true}'];
        yield 'invalid json' => ['enable', '{'];
        yield 'not an object' => ['disable', '[]'];
        yield 'oversized' => ['disable', str_repeat(' ', 129)];
    }

    public function test_invalid_user_id_cannot_reach_persistence(): void
    {
        $this->expectException(InvalidInput::class);
        UserStatusIntent::userId('not-a-user-id');
    }
}
