<?php

declare(strict_types=1);

namespace Tests\Unit\Controllers;

use App\Controllers\AccountPasswords;
use App\Services\AccountReads;
use CodeIgniter\Config\Factories;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Throttle\ThrottlerInterface;
use Config\AccountTransport;
use Config\App;
use Config\Services;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\RequestPasswordReset;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Psr\Log\NullLogger;

/**
 * Class AccountPasswordsTest
 */
final class AccountPasswordsTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $settings = new AccountTransport();
        $settings->resetKey = bin2hex(random_bytes(32));
        Factories::injectMock('config', AccountTransport::class, $settings);
    }

    protected function tearDown(): void
    {
        Services::resetSingle('accountReads');
        Services::resetSingle('fightSynchronousCommandBus');
        Services::resetSingle('throttler');
        Factories::reset('config');
        parent::tearDown();
    }

    public function test_throttled_and_dispatched_reset_requests_share_an_acknowledgement(): void
    {
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects($this->once())->method('execute')->with(self::callback(
            static fn (RequestPasswordReset $command): bool =>
                $command->toArray() === ['email' => 'synthetic@example.test']
        ));
        $throttler = $this->createStub(ThrottlerInterface::class);
        $throttler->method('check')->willReturnOnConsecutiveCalls(true, true, false);
        Services::injectMock('fightSynchronousCommandBus', $bus);
        Services::injectMock('throttler', $throttler);
        $request = $this->admittedRequest();
        $controller = new AccountPasswords();
        $controller->initController($request, new Response(new App()), new NullLogger());
        $accepted = $controller->requestReset();
        $controller->initController($request, new Response(new App()), new NullLogger());
        $throttled = $controller->requestReset();

        self::assertSame(200, $accepted->getStatusCode());
        self::assertSame($accepted->getStatusCode(), $throttled->getStatusCode());
        self::assertSame($accepted->getBody(), $throttled->getBody());
        self::assertSame('no-store', $throttled->getHeaderLine('Cache-Control'));
    }

    public function test_unconfigured_reset_delivery_acknowledges_without_dispatch(): void
    {
        config(AccountTransport::class)->resetKey = '';
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects($this->never())->method('execute');
        $throttler = $this->createMock(ThrottlerInterface::class);
        $throttler->expects($this->exactly(2))->method('check')->willReturn(true);
        Services::injectMock('fightSynchronousCommandBus', $bus);
        Services::injectMock('throttler', $throttler);
        $controller = new AccountPasswords();
        $controller->initController($this->admittedRequest(), new Response(new App()), new NullLogger());

        $response = $controller->requestReset();

        self::assertSame(200, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"status":"success","data":{"accepted":true}}',
            $response->getBody()
        );
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    public function test_reset_request_requires_admission_before_dispatch(): void
    {
        $request = $this->admittedRequest();
        $request->removeHeader('X-CSRF-Proof');
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects($this->never())->method('execute');
        Services::injectMock('fightSynchronousCommandBus', $bus);
        $controller = new AccountPasswords();
        $controller->initController($request, new Response(new App()), new NullLogger());

        self::assertSame(403, $controller->requestReset()->getStatusCode());
    }

    /**
     * Builds a synthetic request with an exact origin and nonce-bound proof
     */
    private function admittedRequest(): IncomingRequest
    {
        $origin = 'https://account.test';
        $key = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $expiry = time() + 180;
        $digest = hash_hmac('sha256', "account-csrf-v1\n$origin\n$nonce\n$expiry", $key);
        Services::injectMock('accountReads', new AccountReads($origin, $key));
        $config = new App();
        $request = new IncomingRequest(
            $config,
            new SiteURI($config, 'api/v1/auth/password-reset'),
            '{"email":"synthetic@example.test"}',
            new UserAgent()
        );
        $request->setGlobal('server', ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/v1/auth/password-reset']);
        $request->setHeader('Host', 'account.test');
        $request->setHeader('Origin', $origin);
        $request->setHeader('Content-Type', 'application/json');
        $request->setHeader('Cookie', '__Secure-codeigniter_account_csrf='.$nonce);
        $request->setHeader('X-CSRF-Proof', "$expiry.$digest");

        return $request;
    }
}
