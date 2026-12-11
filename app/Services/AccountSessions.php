<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Cookie\Cookie;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Application\AccessControl\User\Security\TokenSet;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Error\Exception\StateConflict;
use JsonException;
use LogicException;
use SensitiveParameter;
use stdClass;
use Throwable;

/**
 * Class AccountSessions
 */
final readonly class AccountSessions
{
    private const string REFRESH = '__Secure-codeigniter_account_refresh';

    /**
     * Constructs AccountSessions
     */
    public function __construct(private UserAuthentication $users, private SessionLifecycle $sessions)
    {
    }

    /**
     * Decodes a bounded JSON object, with no form or query fallback
     *
     * @return array<string, mixed>
     */
    public static function payload(IncomingRequest $request): array
    {
        $mediaType = strtolower(explode(';', AccountReads::header($request, 'Content-Type') ?? '', 2)[0]);
        $body = $request->getBody();
        if ($mediaType !== 'application/json' || !is_string($body) || strlen($body) > 4096) {
            throw new InvalidInput();
        }
        try {
            $json = json_decode($body, false, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidInput();
        }
        if (!$json instanceof stdClass) {
            throw new InvalidInput();
        }

        return get_object_vars($json);
    }

    /**
     * Enforces the public password length contract without truncation
     */
    public static function validPassword(#[SensitiveParameter] mixed $value, int $min): bool
    {
        return is_string($value) && !str_contains($value, "\0")
            && mb_strlen($value) >= $min && mb_strlen($value) <= 128;
    }

    /**
     * Clears the current browser's refresh cookie without issuing a replacement
     */
    public static function retireCookie(ResponseInterface $response): ResponseInterface
    {
        return self::cookie($response, '', 1);
    }

    /**
     * Handles one admitted cookie-backed account mutation
     */
    public function mutate(string $action, IncomingRequest $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $body = self::payload($request);
            $tokens = match ($action) {
                'login'    => $this->login($body),
                'activate' => $this->activate($body),
                'refresh'  => $this->refresh($request, $body),
                'logout'   => $this->logout($request, $body),
                default    => throw new LogicException('Unknown account mutation.')
            };
            if ($tokens === null) {
                return AccountReads::success(self::retireCookie($response), null);
            }
            $expires = $tokens->getAccessTokenExpiresAt()->getTimestamp();
            self::cookie(
                $response,
                $tokens->getRefreshCredential()->toString(),
                $tokens->isRemembered() ? $tokens->getRefreshExpiresAt()->getTimestamp() : 0
            );

            return AccountReads::success($response, [
                'access_token' => $tokens->getAccessToken()->toString(),
                'issued_at'    => $expires - 900,
                'expires_at'   => $expires
            ]);
        } catch (Throwable $failure) {
            if ($failure instanceof AuthenticationRequired && in_array($action, ['refresh', 'logout'], true)) {
                self::retireCookie($response);
            }

            return AccountReads::error($response, $failure);
        }
    }

    /**
     * Sends a native Secure cookie over the browser-facing HTTPS origin
     */
    private static function cookie(
        ResponseInterface $response,
        #[SensitiveParameter] string $value,
        int $expires
    ): ResponseInterface {
        $cookie = new Cookie(self::REFRESH, $value, [
            'prefix'   => '',
            'domain'   => '',
            'path'     => '/api/v1/auth',
            'secure'   => true,
            'httponly' => true,
            'samesite' => Cookie::SAMESITE_STRICT,
            'expires'  => $expires
        ]);

        return $response->appendHeader('Set-Cookie', $cookie->toHeaderString());
    }

    /**
     * Checks the login request before dispatching the released operation
     *
     * @param array<string, mixed> $body
     */
    private function login(#[SensitiveParameter] array $body): TokenSet
    {
        $email = $body['email'] ?? null;
        $password = $body['password'] ?? null;
        $remember = $body['remember'] ?? null;
        if (
            count($body) !== 3 || !is_string($email) || $email === '' || strlen($email) > 254
            || !self::validPassword($password, 1) || !is_string($password) || !is_bool($remember)
        ) {
            throw new InvalidInput();
        }

        return $this->users->login($email, $password, $remember);
    }

    /**
     * Checks the activation request before dispatching the released operation
     *
     * @param array<string, mixed> $body
     */
    private function activate(#[SensitiveParameter] array $body): TokenSet
    {
        $id = $body['user_id'] ?? null;
        $credential = $body['credential'] ?? null;
        $password = $body['password'] ?? null;
        if (
            count($body) !== 4 || !is_string($id)
            || preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/', $id) !== 1
            || !is_string($credential) || preg_match('/\A[0-9a-f]{64}\z/', $credential) !== 1
            || !self::validPassword($password, 8) || !is_string($password)
            || ($body['password_confirmation'] ?? null) !== $password
        ) {
            throw new InvalidInput();
        }

        return $this->users->activate(UserId::fromString($id), $credential, $password);
    }

    /**
     * Replaces only the presented current refresh credential
     *
     * @phpstan-param array<string, mixed> $body
     */
    private function refresh(IncomingRequest $request, array $body): TokenSet
    {
        $result = $this->sessions->refresh($this->presented($request, $body));

        return $result->getTokenSet() ?? throw new StateConflict('Refresh already rotated.');
    }

    /**
     * Ends the current refresh session before retiring its cookie
     *
     * @phpstan-param array<string, mixed> $body
     */
    private function logout(IncomingRequest $request, array $body): null
    {
        $this->sessions->logout($this->presented($request, $body));

        return null;
    }

    /**
     * Reads the exact scoped refresh cookie for a cookie-only operation
     *
     * @phpstan-param array<string, mixed> $body
     */
    private function presented(IncomingRequest $request, array $body): string
    {
        if ($body !== []) {
            throw new InvalidInput();
        }
        $value = AccountReads::cookie($request, self::REFRESH);
        if ($value === null || preg_match('/\A[0-9a-f]{64}\z/', $value) !== 1) {
            throw new AuthenticationRequired();
        }

        return $value;
    }
}
