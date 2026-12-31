<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Cookie\Cookie;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Application\AccessControl\User\Security\TokenSet;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Validation\Data\JsonObjectDecoder;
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
     * Decodes a bounded form body while retaining PHP's existing repeated-name handling
     *
     * @return array<string, mixed>
     */
    public static function payload(IncomingRequest $request): array
    {
        try {
            $json = json_decode(self::jsonBody($request), false, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidInput();
        }
        if (!$json instanceof stdClass) {
            throw new InvalidInput();
        }

        return get_object_vars($json);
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
    public function mutate(
        string $action,
        #[SensitiveParameter] IncomingRequest $request,
        ResponseInterface $response,
        ?Validation $validation
    ): ResponseInterface {
        try {
            if ($validation === null) {
                // Refresh and logout already require an empty object.
                $body = JsonObjectDecoder::decode(self::jsonBody($request));
            } else {
                $body = PasswordTrace::withoutArguments(static fn (): array =>
                    AccountValidation::declaredInput($validation, $request));
            }
            $tokens = match ($action) {
                'login'    => $this->login($body),
                'activate' => $this->activate($body),
                'refresh'  => $this->refresh($request, $body),
                'logout'   => $this->logout($request, $body),
                default    => throw new LogicException('Unknown account mutation.')
            };
            if ($tokens === null) {
                return BrowserTransport::success(self::retireCookie($response), null);
            }
            $expires = $tokens->getAccessTokenExpiresAt()->getTimestamp();
            self::cookie(
                $response,
                $tokens->getRefreshCredential()->toString(),
                $tokens->isRemembered() ? $tokens->getRefreshExpiresAt()->getTimestamp() : 0
            );

            return BrowserTransport::success($response, [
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
     * Checks the media type and bounds the JSON submission before decoding
     */
    private static function jsonBody(#[SensitiveParameter] IncomingRequest $request): string
    {
        $mediaType = strtolower(explode(';', BrowserTransport::header($request, 'Content-Type') ?? '', 2)[0]);
        $body = $request->getBody();
        if ($mediaType !== 'application/json' || !is_string($body) || strlen($body) > 4096) {
            throw new InvalidInput();
        }

        return $body;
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
        $remember = $body['remember'] ?? null;
        if (!is_bool($remember)) {
            throw new InvalidInput();
        }

        return $this->users->login(
            AccountValidation::email($body['email'] ?? null),
            AccountValidation::password($body['password'] ?? null),
            $remember
        );
    }

    /**
     * Checks the activation request before dispatching the released operation
     *
     * @param array<string, mixed> $body
     */
    private function activate(#[SensitiveParameter] array $body): TokenSet
    {
        $input = AccountValidation::credentialInput($body);

        return $this->users->activate($input['user'], $input['credential'], $input['password']);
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
