<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\StarterGreeting;
use PHPUnit\Framework\TestCase;

/**
 * Class StarterGreetingTest
 */
final class StarterGreetingTest extends TestCase
{
    public function test_returns_the_public_page_title(): void
    {
        self::assertSame('Fight CodeIgniter Starter', (new StarterGreeting())->title());
    }

    public function test_returns_the_public_greeting(): void
    {
        self::assertSame('Hello, world.', (new StarterGreeting())->message());
    }
}
