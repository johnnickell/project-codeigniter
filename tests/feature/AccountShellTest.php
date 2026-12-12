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

    #[DataProvider('browserRoutes')]
    public function test_direct_browser_get_serves_the_same_credential_free_boot_contract(string $path): void
    {
        service('superglobals')->setServer('REQUEST_URI', $path);

        $result = $this->get($path);

        $result->assertOK();
        $result->assertHeader('Referrer-Policy', 'no-referrer');
        self::assertStringContainsString('no-store', $result->response()->getHeaderLine('Cache-Control'));
        self::assertStringContainsString(
            'data-schema-version="2" data-api-base-path="/api/v1"',
            (string) $result->response()->getBody()
        );
    }

    /**
     * Supplies only explicitly supported browser paths
     *
     * @return iterable<string, array{string}>
     */
    public static function browserRoutes(): iterable
    {
        yield 'sign-in' => ['/login'];
        yield 'activation' => ['/activate'];
        yield 'account' => ['/account'];
        yield 'reset request' => ['/reset-password'];
        yield 'reset completion' => ['/reset-password/complete'];
        yield 'password change' => ['/account/password'];
        yield 'query does not change the path' => ['/login?source=invite'];
    }

    #[DataProvider('nativeMisses')]
    public function test_requests_outside_the_browser_allowlist_keep_native_routing(string $method, string $path): void
    {
        service('superglobals')->setServer('REQUEST_URI', $path);
        $this->expectException(PageNotFoundException::class);

        $this->call($method, $path);
    }

    /**
     * Supplies requests that must not be mistaken for browser routes
     *
     * @return iterable<string, array{string, string}>
     */
    public static function nativeMisses(): iterable
    {
        yield 'API root' => ['get', '/api/v1'];
        yield 'API target' => ['post', '/api/v1/missing'];
        yield 'missing asset' => ['get', '/assets/account/missing.js'];
        yield 'operational miss' => ['get', '/healthz'];
        yield 'unknown browser URL' => ['get', '/account/missing'];
        yield 'wrong browser method' => ['post', '/login'];
        yield 'sign-in with trailing slash' => ['get', '/login/'];
        yield 'activation with trailing slash' => ['get', '/activate/'];
        yield 'account with trailing slash' => ['get', '/account/'];
        yield 'dot segment normalized by routing' => ['get', '/extra/../activate'];
    }
}
