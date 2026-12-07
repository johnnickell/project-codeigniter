<?php

declare(strict_types=1);

namespace Tests\Unit;

use Config\FightCommon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class FightCommonTest
 */
final class FightCommonTest extends TestCase
{
    /**
     * @param string $property
     * @param callable(FightCommon): string $resolve
     */
    #[DataProvider('credentials')]
    public function test_prefers_trimmed_configuration(string $property, callable $resolve, string $fallback): void
    {
        $config = new FightCommon();
        $config->{$property} = "  configured {$property}\t";

        self::assertSame('configured '.$property, $resolve($config));
    }

    /**
     * @param string $property
     * @param callable(FightCommon): string $resolve
     */
    #[DataProvider('credentials')]
    public function test_uses_the_local_default_for_blank_configuration(
        string $property,
        callable $resolve,
        string $fallback
    ): void {
        $config = new FightCommon();
        $config->{$property} = " \t";

        self::assertSame($fallback, $resolve($config));
    }

    /**
     * Provides each credential's resolver and expected testing-profile value
     *
     * @return iterable<string, array{string, callable(FightCommon): string, string}>
     */
    public static function credentials(): iterable
    {
        yield 'JWT secret' => [
            'jwtSecret', static fn (FightCommon $config): string => $config->jwtSecretForEnvironment(),
            str_repeat('a', 64)
        ];
        yield 'Mercure URL' => [
            'mercureUrl', static fn (FightCommon $config): string => $config->mercureUrlForEnvironment(),
            'http://localhost/.well-known/mercure'
        ];
        yield 'Mercure JWT' => [
            'mercureJwt', static fn (FightCommon $config): string => $config->mercureJwtForEnvironment(),
            'local-profile-token'
        ];
        yield 'Twilio SID' => [
            'twilioAccountSid', static fn (FightCommon $config): string => $config->twilioAccountSidForEnvironment(),
            'AC'.str_repeat('0', 32)
        ];
        yield 'Twilio token' => [
            'twilioAuthToken', static fn (FightCommon $config): string => $config->twilioAuthTokenForEnvironment(),
            'local-profile-token'
        ];
    }
}
