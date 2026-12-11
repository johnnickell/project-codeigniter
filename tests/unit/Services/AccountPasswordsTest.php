<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\AccountPasswords;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\Throttle\ThrottlerInterface;
use Config\App;
use Fight\AccessControl\Adapter\Http\CodeIgniter\RequestContexts;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Class AccountPasswordsTest
 */
final class AccountPasswordsTest extends TestCase
{
    public function test_throttled_and_dispatched_reset_requests_share_an_acknowledgement(): void
    {
        $dispatched = [];
        $throttler = $this->createStub(ThrottlerInterface::class);
        $throttler->method('check')->willReturnOnConsecutiveCalls(true, true, false);
        $passwords = new AccountPasswords(
            static function (EmailAddress $email) use (&$dispatched): void {
                $dispatched[] = $email->canonical();
            },
            static fn (): never => throw new LogicException('Reset acknowledgement must not open password authority.'),
            new RequestContexts(),
            $throttler
        );
        $request = $this->createMock(IncomingRequest::class);
        $request->method('header')->with('Content-Type')->willReturn(new \CodeIgniter\HTTP\Header(
            'Content-Type',
            'application/json'
        ));
        $request->method('getBody')->willReturn('{"email":"synthetic@example.test"}');

        $accepted = $passwords->request($request, new Response(new App()));
        $throttled = $passwords->request($request, new Response(new App()));

        self::assertSame(['synthetic@example.test'], $dispatched);
        self::assertSame($accepted->getStatusCode(), $throttled->getStatusCode());
        self::assertSame($accepted->getBody(), $throttled->getBody());
        self::assertSame('no-store', $throttled->getHeaderLine('Cache-Control'));
    }
}
