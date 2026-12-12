<?php

declare(strict_types=1);

namespace Tests\Unit\Controllers\Password;

use App\Controllers\Password\RequestResetAction;
use App\Services\PasswordInputs;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Services;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Class RequestResetActionTest
 */
final class RequestResetActionTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        Services::resetSingle('fightSynchronousCommandBus');
        Services::resetSingle('passwordInputs');
        parent::tearDown();
    }

    public function test_an_unconfirmed_dispatch_returns_the_same_acknowledgement_without_retry(): void
    {
        $request = $this->request();
        $inputs = new PasswordInputs();
        $inputs->publish($request, [
            'form'  => 'password_reset_request',
            'email' => EmailAddress::fromString('synthetic@example.test')
        ]);
        Services::injectMock('passwordInputs', $inputs);
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects($this->once())->method('execute')->willThrowException(new RuntimeException());
        Services::injectMock('fightSynchronousCommandBus', $bus);
        $action = new RequestResetAction();
        $action->initController($request, new Response(new App()), new NullLogger());

        $response = $action->handle();

        self::assertSame(200, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString('{"status":"success","data":{"accepted":true}}', $response->getBody());
    }

    public function test_action_without_admitted_input_cannot_dispatch(): void
    {
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects($this->never())->method('execute');
        Services::injectMock('fightSynchronousCommandBus', $bus);
        $action = new RequestResetAction();
        $action->initController($this->request(), new Response(new App()), new NullLogger());

        $response = $action->handle();

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    /**
     * Creates a native request without a validated body
     */
    private function request(): IncomingRequest
    {
        $config = new App();

        return new IncomingRequest($config, new SiteURI($config, 'api/v1/auth/password-reset'), '', new UserAgent());
    }
}
