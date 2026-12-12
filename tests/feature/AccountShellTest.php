<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Class AccountShellTest
 */
final class AccountShellTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    #[DataProvider('htmlPreferences')]
    public function test_unmatched_get_serves_the_credential_free_shell(string $accept): void
    {
        $result = $this->withHeaders(['Accept' => $accept])->get('/unmatched/deep/link');

        $result->assertOK();
        $result->assertHeader('Content-Type', 'text/html; charset=UTF-8');
        $result->assertHeader('Referrer-Policy', 'no-referrer');
        $result->assertHeader('Vary', 'Accept');
        self::assertStringContainsString('no-store', $result->response()->getHeaderLine('Cache-Control'));
        self::assertStringContainsString(
            'data-schema-version="2" data-api-base-path="/api/v1"',
            (string) $result->response()->getBody()
        );
    }

    /**
     * Supplies preferences that do not strictly prefer explicit JSON
     *
     * @return iterable<string, array{string}>
     */
    public static function htmlPreferences(): iterable
    {
        yield 'no preference' => [''];
        yield 'wildcard' => ['*/*'];
        yield 'implicit JSON with HTML excluded' => ['application/*,text/html;q=0'];
        yield 'HTML preferred' => ['application/json;q=0.2,text/html'];
        yield 'UTF-8 HTML preferred' => ['text/html;charset=UTF-8;q=1,application/json;q=0.5'];
        yield 'tie' => ['application/json,text/html'];
        yield 'more specific JSON excluded' => ['application/json;q=0,*/*'];
    }

    #[DataProvider('jsonPreferences')]
    public function test_json_preference_returns_one_jsend_object(string $accept): void
    {
        $result = $this->withHeaders(['Accept' => $accept])->get('/unmatched/deep/link');

        $result->assertStatus(404);
        $result->assertHeader('Content-Type', 'application/json');
        $result->assertHeader('Vary', 'Accept');
        $result->assertHeader('Cache-Control', 'no-store');
        self::assertSame(
            'fail',
            json_decode((string) $result->response()->getBody(), false, 512, JSON_THROW_ON_ERROR)->status
        );
    }

    /**
     * Supplies explicit JSON preferences above HTML's effective quality
     *
     * @return iterable<string, array{string}>
     */
    public static function jsonPreferences(): iterable
    {
        yield 'JSON only' => ['application/json'];
        yield 'media type is case insensitive' => ['Application/JSON'];
        yield 'weighted' => ['text/html;q=0.4,application/json;q=0.9'];
        yield 'HTML specific exclusion' => ['*/*,text/html;q=0,application/json;q=0.9'];
        yield 'UTF-8 HTML specifically excluded' => ['text/html,text/html;charset=utf-8;q=0,application/json;q=0.5'];
    }

    public function test_native_home_wins_even_when_json_is_preferred(): void
    {
        $result = $this->withHeaders(['Accept' => 'application/json'])->get('/');

        $result->assertOK();
        self::assertStringNotContainsString('account-root', (string) $result->response()->getBody());
    }

    public function test_unmatched_post_does_not_fall_back(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->post('/unmatched/deep/link');
    }
}
