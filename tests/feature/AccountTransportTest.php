<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Migrations\CreateAccountPasswordResets;
use App\Database\Migrations\CreateAccountSessions;
use App\Database\Migrations\CreateAccountUsers;
use App\Persistence\AccountUserStore;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\AccountTransport;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\PermissionDeclaration;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Auth\Security\JwtEncoder;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

/**
 * Class AccountTransportTest
 */
final class AccountTransportTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const string NONCE = '__Secure-codeigniter_account_csrf';
    private const string ORIGIN = 'https://account.test';
    private const string CSRF = '/api/v1/auth/csrf';

    protected function setUp(): void
    {
        parent::setUp();
        Services::resetSingle('response');
        Services::resetSingle('accountReads');
    }

    protected function tearDown(): void
    {
        service('superglobals')->unsetServer('HTTPS');
        Services::resetSingle('response');
        Services::resetSingle('accountReads');
        parent::tearDown();
    }

    public function test_csrf_bootstrap_issues_a_short_lived_proof_and_a_private_nonce(): void
    {
        $this->configureTransport();

        $result = $this->withHeaders(['Host' => 'account.test', 'Sec-Fetch-Site' => 'same-origin'])->get(self::CSRF);

        $result->assertOK();
        self::assertStringContainsString('no-store', $result->response()->getHeaderLine('Cache-Control'));
        $envelope = json_decode((string) $result->response()->getBody());
        self::assertInstanceOf(stdClass::class, $envelope);
        self::assertSame('success', $envelope->status);
        self::assertIsInt($envelope->data->expires_at);
        self::assertMatchesRegularExpression(
            '/^'.$envelope->data->expires_at.'\\.[a-f0-9]{64}$/',
            $envelope->data->proof
        );
        self::assertGreaterThan(time(), $envelope->data->expires_at);
        self::assertLessThanOrEqual(time() + 900, $envelope->data->expires_at);
        $cookie = $result->response()->getHeaderLine('Set-Cookie');
        self::assertMatchesRegularExpression(
            '/^'.self::NONCE.'=[a-f0-9]{64}; Path=\/api\/v1\/auth; Secure; HttpOnly; SameSite=Strict$/',
            $cookie
        );
        $nonce = substr($cookie, strlen(self::NONCE) + 1, 64);
        self::assertStringNotContainsString($nonce, (string) $result->response()->getBody());
    }

    public function test_tls_termination_can_forward_plain_http_to_php(): void
    {
        $this->configureTransport('off');

        $result = $this->withHeaders(['Host' => 'account.test', 'Origin' => self::ORIGIN])->get(self::CSRF);

        $result->assertOK();
        self::assertStringContainsString('; Secure;', $result->response()->getHeaderLine('Set-Cookie'));
    }

    public function test_existing_nonce_is_reused_to_avoid_invalidating_other_tabs(): void
    {
        $this->configureTransport();
        $nonce = self::NONCE.'='.str_repeat('a', 64);

        $result = $this->withHeaders(['Host' => 'account.test', 'Cookie' => $nonce])->get(self::CSRF);

        $result->assertOK();
        self::assertFalse($result->response()->hasHeader('Set-Cookie'));
    }

    /**
     * @param string                $tls
     * @param array<string, string> $headers
     * @param integer               $status
     */
    #[DataProvider('refusedRequests')]
    public function test_bootstrap_refuses_untrusted_transport_without_issuing_a_nonce(
        string $tls,
        array $headers,
        int $status
    ): void {
        $this->configureTransport($tls);

        $result = $this->withHeaders($headers)->get(self::CSRF);

        $result->assertStatus($status);
        self::assertStringContainsString('no-store', $result->response()->getHeaderLine('Cache-Control'));
        self::assertFalse($result->response()->hasHeader('Set-Cookie'));
        self::assertSame([
            'status' => 'fail',
            'data'   => ['message' => $status === 400 ? 'Invalid input.' : 'Permission denied.']
        ], json_decode((string) $result->response()->getBody(), true));
    }

    /**
     * Supplies untrusted requests and their expected refusal
     *
     * @return iterable<string, array{string, array<string, string>, int}>
     */
    public static function refusedRequests(): iterable
    {
        yield 'insecure origin' => ['off', ['Host' => 'account.test', 'Origin' => 'http://account.test'], 403];
        yield 'forwarded host is ignored' => ['off', [
            'Host' => 'elsewhere.test', 'X-Forwarded-Host' => 'account.test', 'X-Forwarded-Proto' => 'https'
        ], 403];
        yield 'noncanonical host' => ['on', ['Host' => 'account.test:443'], 403];
        yield 'foreign origin' => ['on', ['Host' => 'account.test', 'Origin' => 'https://elsewhere.test'], 403];
        yield 'empty origin' => ['on', ['Host' => 'account.test', 'Origin' => ''], 403];
        yield 'foreign fetch' => ['on', ['Host' => 'account.test', 'Sec-Fetch-Site' => 'cross-site'], 403];
        $duplicate = self::NONCE.'='.str_repeat('a', 64);
        yield 'ambiguous nonce' => ['on', ['Host' => 'account.test', 'Cookie' => "$duplicate; $duplicate"], 400];
    }

    public function test_mutation_admission_binds_proof_to_the_nonce_host_and_explicit_https_origin(): void
    {
        $this->configureTransport('off');
        $nonce = self::NONCE.'='.str_repeat('a', 64);
        $bootstrap = $this->withHeaders(['Host' => 'account.test', 'Cookie' => $nonce])->get(self::CSRF);
        $proof = json_decode((string) $bootstrap->response()->getBody())->data->proof;
        $request = $this->setupRequest('POST', '/api/v1/auth/login');
        $request->setGlobal('server', ['REQUEST_METHOD' => 'POST']);
        $request->setHeader('Host', 'account.test');
        $request->setHeader('Origin', self::ORIGIN);
        $request->setHeader('Cookie', $nonce);
        $request->setHeader('X-CSRF-Proof', $proof);
        $gateway = service('accountReads');
        $response = service('response');

        self::assertNull($gateway->rejectMutation($request, $response));
        $request->setHeader('Cookie', self::NONCE.'='.str_repeat('b', 64));
        self::assertSame(403, $gateway->rejectMutation($request, $response)?->getStatusCode());
        $request->setHeader('Cookie', $nonce);
        $request->removeHeader('Origin');
        self::assertSame(403, $gateway->rejectMutation($request, $response)?->getStatusCode());
    }

    public function test_an_origin_without_a_csrf_key_fails_closed(): void
    {
        $this->configureTransport();
        config(AccountTransport::class)->csrfKey = '';

        $result = $this->withHeaders(['Host' => 'account.test'])->get(self::CSRF);

        $result->assertStatus(503);
        self::assertFalse($result->response()->hasHeader('Set-Cookie'));
        self::assertSame([
            'status'  => 'error',
            'message' => 'Service unavailable.'
        ], json_decode((string) $result->response()->getBody(), true));
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function publicForms(): iterable
    {
        $newPassword = ['password' => 'password', 'password_confirmation' => 'passwordConfirmation'];
        yield 'login' => ['login', ['email' => 'email', 'password' => 'password']];
        yield 'activation' => ['invitation_activation', $newPassword];
        yield 'reset request' => ['password_reset_request', ['email' => 'email']];
        yield 'reset completion' => ['password_reset_completion', $newPassword];
        yield 'change password' => ['password_change', ['current_password' => 'currentPassword'] + $newPassword];
    }

    /**
     * @phpstan-param array<string, string> $fields
     */
    #[DataProvider('publicForms')]
    public function test_account_form_metadata_contains_only_public_fields(string $form, array $fields): void
    {
        $this->configureTransport();
        $path = '/api/v1/validations/'.$form;

        $result = $this->withHeaders(['Host' => 'account.test'])->get($path);

        $result->assertOK();
        self::assertStringContainsString('no-store', $result->response()->getHeaderLine('Cache-Control'));
        $envelope = json_decode((string) $result->response()->getBody());
        self::assertInstanceOf(stdClass::class, $envelope);
        self::assertSame('success', $envelope->status);
        self::assertSame(1, $envelope->data->schema_version);
        self::assertSame($form, $envelope->data->form_name);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $envelope->data->revision);
        self::assertSame('application/json', $result->response()->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $result->response()->getHeaderLine('Cache-Control'));
        self::assertSame($fields, array_map(
            static fn (stdClass $field): string => $field->client_field,
            (array) $envelope->data->fields
        ));
        if ($form === 'login') {
            $rules = array_column($envelope->data->fields->email->rules, 'args', 'type');
            self::assertSame(['254'], $rules['MaxLength']);
        }
        if (isset($fields['password_confirmation'])) {
            $rules = array_column($envelope->data->fields->password_confirmation->rules, null, 'type');
            self::assertSame(['password'], $rules['Same']->depends_on);
            self::assertSame('The passwords must match.', $rules['Same']->message);
        }
    }

    public function test_an_unknown_form_returns_not_found(): void
    {
        $this->configureTransport();

        $result = $this->withHeaders(['Host' => 'account.test'])->get('/api/v1/validations/email_change');

        $result->assertStatus(404);
    }

    public function test_native_permission_route_challenges_anonymous_account_reads(): void
    {
        $this->configureTransport('off');
        config(AccountTransport::class)->accessKey = bin2hex(random_bytes(32));

        $result = $this->withHeaders(['Host' => 'account.test'])->get('/api/v1/me');

        $result->assertStatus(401);
        self::assertSame('Bearer', $result->response()->getHeaderLine('WWW-Authenticate'));
        self::assertSame('fail', json_decode((string) $result->response()->getBody())->status);
    }

    #[DataProvider('protectedAccountRoutes')]
    public function test_an_authenticated_account_without_the_permission_is_denied(
        string $method,
        string $route,
        ?string $permission = null
    ): void {
        $this->configureTransport('off');
        $key = bin2hex(random_bytes(32));
        config(AccountTransport::class)->accessKey = $key;
        $db = Database::connect();
        require_once APPPATH.'Database/Migrations/2026-12-07-000000_CreateAccountSessions.php';
        require_once APPPATH.'Database/Migrations/2026-12-07-000001_CreateAccountUsers.php';
        require_once APPPATH.'Database/Migrations/2026-12-07-000003_CreateAccountPasswordResets.php';
        $forge = Database::forge($db);
        $sessions = new CreateAccountSessions($forge);
        $accounts = new CreateAccountUsers($forge);
        $sessions->up();
        $accounts->up();
        (new CreateAccountPasswordResets($forge))->up();
        try {
            $now = new DateTimeImmutable();
            $pending = User::invite(UserId::generate(), EmailAddress::fromString('fixture@example.test'), $now);
            $active = clone $pending;
            $active->activate(PasswordHash::fromString(password_hash('synthetic fixture', PASSWORD_BCRYPT)), $now);
            $session = RefreshSession::start(
                RefreshSessionId::generate(),
                $active->getId(),
                RefreshCredential::fromString(bin2hex(random_bytes(32))),
                $now,
                $now->modify('+1 hour'),
                $now->modify('+2 hours'),
                $active->getAuthenticationVersion(),
                false
            );
            $users = new AccountUserStore($db);
            self::assertTrue($db->transBegin());
            $users->add($pending);
            self::assertTrue($users->replaceAuthenticationAuthorityAndAddRefreshSession($pending, $active, $session));
            self::assertTrue($db->transCommit());
            $token = (new JwtEncoder($key))->encode([
                'auth_version' => $active->getAuthenticationVersion(),
                'iat'          => $now->getTimestamp(),
                'sid'          => $session->getId()->toString(),
                'sub'          => $active->getId()->toString(),
                'type'         => 'access'
            ], $now->modify('+15 minutes'));

            $result = $this->withHeaders([
                'Host'          => 'account.test',
                'Origin'        => self::ORIGIN,
                'Authorization' => 'Bearer '.$token
            ])->call($method, $route);

            $result->assertStatus(403);
            self::assertSame('no-store', $result->response()->getHeaderLine('Cache-Control'));
            if ($permission !== null) {
                $declaration = service('router')->getMatchedRouteOptions()[PermissionDeclaration::class] ?? null;
                self::assertInstanceOf(PermissionDeclaration::class, $declaration);
                self::assertCount(1, $declaration->getRequirements());
                self::assertSame($permission, $declaration->getRequirements()[0]->toString());
            }
        } finally {
            if ($db->transDepth > 0) {
                $db->transRollback();
            }
            $forge->dropTable('account_password_resets');
            $accounts->down();
            $sessions->down();
        }
    }

    /**
     * @return iterable<string, array{string, string, 2?: string}>
     */
    public static function protectedAccountRoutes(): iterable
    {
        $user = '/api/v1/users/22222222-2222-4222-8222-222222222222';
        yield 'current principal' => ['GET', '/api/v1/me', 'READ_SELF_ACCOUNT'];
        yield 'password change' => ['POST', '/api/v1/auth/password/change'];
        yield 'Users list' => ['GET', '/api/v1/users', 'READ_USERS'];
        yield 'User detail' => ['GET', $user, 'READ_USERS'];
        yield 'enable User' => ['POST', $user.'/enable', 'ENABLE_USERS'];
        yield 'disable User' => ['POST', $user.'/disable', 'DISABLE_USERS'];
        yield 'restore User' => ['POST', $user.'/restore', 'RESTORE_USERS'];
    }

    public function test_owned_session_list_requires_native_bearer_admission(): void
    {
        $this->configureTransport('off');
        config(AccountTransport::class)->accessKey = bin2hex(random_bytes(32));

        $result = $this->withHeaders(['Host' => 'account.test', 'Accept' => 'application/json'])
            ->get('/api/v1/me/sessions?page=1&per_page=25');

        $result->assertStatus(401);
        self::assertSame('Bearer', $result->response()->getHeaderLine('WWW-Authenticate'));
        self::assertSame('no-store', $result->response()->getHeaderLine('Cache-Control'));
    }

    public function test_native_permission_route_fails_closed_without_the_access_key(): void
    {
        $this->configureTransport('off');
        config(AccountTransport::class)->accessKey = '';

        $result = $this->withHeaders(['Host' => 'account.test'])->get('/api/v1/me');

        $result->assertStatus(503);
        self::assertSame('no-store', $result->response()->getHeaderLine('Cache-Control'));
    }

    public function test_wrong_method_does_not_receive_the_account_shell(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->post(self::CSRF);
    }

    /**
     * Configures synthetic local admission settings
     */
    private function configureTransport(string $tls = 'on'): void
    {
        $config = config(AccountTransport::class);
        $config->origin = self::ORIGIN;
        $config->csrfKey = bin2hex(random_bytes(32));
        service('superglobals')->setServer('HTTPS', $tls);
    }
}
