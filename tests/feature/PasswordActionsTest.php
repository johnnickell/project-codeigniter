<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use CodeIgniter\Throttle\ThrottlerInterface;
use Config\AccountTransport;
use Config\Services;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\AdmissionMode;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\PermissionDeclaration;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\RequestPasswordReset;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\IncompletePasswordAction;

/**
 * Class PasswordActionsTest
 */
final class PasswordActionsTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const string RESET = 'api/v1/auth/password-reset';
    private const string CHANGE = 'api/v1/auth/password/change';
    private const string ORIGIN = 'https://account.test';
    private const string EMAIL_BODY = '{"email":"synthetic@example.test"}';

    protected function setUp(): void
    {
        parent::setUp();
        $settings = new AccountTransport();
        $settings->origin = self::ORIGIN;
        $settings->csrfKey = bin2hex(random_bytes(32));
        $settings->accessKey = bin2hex(random_bytes(32));
        $settings->resetKey = bin2hex(random_bytes(32));
        Factories::injectMock('config', AccountTransport::class, $settings);
        service('superglobals')->setServer('HTTPS', 'off');
    }

    protected function tearDown(): void
    {
        service('superglobals')->unsetServer('HTTPS');
        Services::reset();
        Factories::reset('config');
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{bool, list<bool>, int}>
     */
    public static function resetAdmissions(): iterable
    {
        yield 'configured and admitted' => [true, [true, true], 1];
        yield 'globally throttled' => [true, [false], 0];
        yield 'email throttled' => [true, [true, false], 0];
        yield 'unconfigured' => [false, [true, true], 0];
    }

    /**
     * @phpstan-param list<bool> $throttle
     */
    #[DataProvider('resetAdmissions')]
    public function test_reset_acknowledges_without_disclosing_whether_it_dispatched(
        bool $configured,
        array $throttle,
        int $dispatches
    ): void {
        if (!$configured) {
            config(AccountTransport::class)->resetKey = '';
        }
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects($this->exactly($dispatches))->method('execute')->with(self::callback(
            static fn (RequestPasswordReset $command): bool =>
                $command->toArray() === ['email' => 'synthetic@example.test']
        ));
        $throttler = $this->createMock(ThrottlerInterface::class);
        $throttler->expects($this->exactly(count($throttle)))->method('check')
            ->willReturnOnConsecutiveCalls(...$throttle);
        Services::injectMock('fightSynchronousCommandBus', $bus);
        Services::injectMock('throttler', $throttler);

        $result = $this->postPassword(self::RESET, self::EMAIL_BODY);

        $result->assertOK();
        self::assertJsonStringEqualsJsonString(
            '{"status":"success","data":{"accepted":true}}',
            (string) $result->response()->getBody()
        );
        self::assertSame('no-store', $result->response()->getHeaderLine('Cache-Control'));
    }

    /**
     * @return iterable<string, array{string, string, bool, int, array<string, mixed>|null}>
     */
    public static function rejectedInputs(): iterable
    {
        $generic = ['message' => 'Invalid input.'];
        yield 'absent CSRF proof' => [self::RESET, self::EMAIL_BODY, false, 403, null];
        yield 'invalid email' => [self::RESET, '{"email":"not an email"}', true, 400, $generic];
        yield 'extra field' => [self::RESET, '{"email":"synthetic@example.test","extra":true}', true, 400, $generic];
        yield 'oversize JSON' => [self::RESET, self::EMAIL_BODY.str_repeat(' ', 4096), true, 400, $generic];
        yield 'reset credential must be lowercase hex' => [self::RESET.'/complete', json_encode([
            'user_id'               => '14ea1418-3f21-4957-aa25-edade998a3ee',
            'credential'            => str_repeat('C', 64),
            'password'              => 'synthetic password',
            'password_confirmation' => 'synthetic password'
        ], JSON_THROW_ON_ERROR), true, 400, $generic];
        yield 'reset password confirmation differs' => [self::RESET.'/complete', json_encode([
            'user_id'               => '14ea1418-3f21-4957-aa25-edade998a3ee',
            'credential'            => str_repeat('c', 64),
            'password'              => 'synthetic password',
            'password_confirmation' => 'synthetic mismatch'
        ], JSON_THROW_ON_ERROR), true, 400, ['fields' => ['body.password_confirmation' => [
            'The passwords must match.'
        ]]]];
    }

    /**
     * @phpstan-param array<string, mixed>|null $data
     */
    #[DataProvider('rejectedInputs')]
    public function test_invalid_requests_stop_before_throttling_or_dispatch(
        string $route,
        string $body,
        bool $csrf,
        int $status,
        ?array $data
    ): void {
        $this->expectNoDispatch();
        $throttler = $this->createMock(ThrottlerInterface::class);
        $throttler->expects($this->never())->method('check');
        Services::injectMock('throttler', $throttler);

        $result = $this->postPassword($route, $body, $csrf);

        $result->assertStatus($status);
        self::assertSame('no-store', $result->response()->getHeaderLine('Cache-Control'));
        if ($data !== null) {
            self::assertSame(['status' => 'fail', 'data' => $data], json_decode(
                (string) $result->response()->getBody(),
                true,
                flags: JSON_THROW_ON_ERROR
            ));
        }
    }

    public function test_password_change_requires_bearer_admission_before_validating_input(): void
    {
        $result = $this->postPassword(self::CHANGE, '{}', false);

        $result->assertStatus(401);
        self::assertSame('Bearer', $result->response()->getHeaderLine('WWW-Authenticate'));
        self::assertFalse($result->response()->hasHeader('Set-Cookie'));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function invalidDeclarations(): iterable
    {
        yield 'validation absent' => ['AccountApi::csrf', 'password_reset_request', true];
        yield 'required rules omitted' => [
            '\\'.IncompletePasswordAction::class.'::handle', 'password_reset_request', true
        ];
        yield 'validation does not match route' => [
            'Password\\CompleteResetAction::handle', 'password_reset_request', true
        ];
        yield 'explicit public declaration absent' => [
            'Password\\RequestResetAction::handle', 'password_reset_request', false
        ];
        yield 'public conflicts with change permission' => [
            'Password\\ChangePasswordAction::handle', 'password_change,READ_SELF_ACCOUNT', true
        ];
        yield 'required permission does not match route' => [
            'Password\\ChangePasswordAction::handle', 'password_change,OTHER_PERMISSION', false
        ];
    }

    #[DataProvider('invalidDeclarations')]
    public function test_native_filter_refuses_invalid_metadata_before_action(
        string $target,
        string $arguments,
        bool $public
    ): void {
        $this->expectNoDispatch();
        $options = ['filter' => 'passwordAction:'.$arguments];
        if ($public) {
            $options[PermissionDeclaration::class] = new PermissionDeclaration(AdmissionMode::PUBLIC);
        }
        service('routes')->loadRoutes()->post('password-metadata-check', $target, $options);

        $result = $this->postPassword('password-metadata-check', self::EMAIL_BODY);

        $result->assertStatus(500);
        self::assertSame('no-store', $result->response()->getHeaderLine('Cache-Control'));
        self::assertFalse($result->response()->hasHeader('Set-Cookie'));
    }

    /**
     * Rejects any invocation of the command bus
     */
    private function expectNoDispatch(): void
    {
        $bus = $this->createMock(SynchronousCommandBus::class);
        $bus->expects($this->never())->method('execute');
        Services::injectMock('fightSynchronousCommandBus', $bus);
    }

    /**
     * Sends a native request with optional valid synthetic origin-bound CSRF proof
     */
    private function postPassword(string $route, string $body, bool $csrf = true): TestResponse
    {
        $headers = ['Host' => 'account.test', 'Origin' => self::ORIGIN, 'Content-Type' => 'application/json'];
        if ($csrf) {
            $origin = self::ORIGIN;
            $nonce = bin2hex(random_bytes(32));
            $expiry = time() + 180;
            $key = config(AccountTransport::class)->csrfKey;
            $digest = hash_hmac('sha256', "account-csrf-v1\n$origin\n$nonce\n$expiry", $key);
            $headers['Cookie'] = '__Secure-codeigniter_account_csrf='.$nonce;
            $headers['X-CSRF-Proof'] = "$expiry.$digest";
        }

        return $this->withHeaders($headers)->withBody($body)->post('/'.$route);
    }
}
