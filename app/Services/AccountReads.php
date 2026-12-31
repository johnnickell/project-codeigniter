<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Cookie\Cookie;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\ServiceUnavailable;
use SensitiveParameter;
use Throwable;

/**
 * Class AccountReads
 */
final readonly class AccountReads
{
    private const string NONCE = '__Secure-codeigniter_account_csrf';
    private const int PROOF_LIFETIME = 900;

    /**
     * Constructs AccountReads
     */
    public function __construct(private string $origin, #[SensitiveParameter] private string $csrfKey)
    {
    }

    /**
     * Reads a cookie without accepting duplicate names
     */
    public static function cookie(IncomingRequest $request, string $name): ?string
    {
        $cookies = BrowserTransport::header($request, 'Cookie');
        if ($cookies === null || strlen($cookies) > 4096) {
            return null;
        }
        $value = null;
        foreach (explode(';', $cookies) as $cookie) {
            $parts = explode('=', ltrim($cookie, " \t"), 2);
            if (rtrim($parts[0], " \t") !== $name) {
                continue;
            }
            if ($value !== null || count($parts) !== 2) {
                return null;
            }
            $value = $parts[1];
        }

        return $value ?? '';
    }

    /**
     * Returns a safe error with account-specific presentation
     */
    public static function error(ResponseInterface $response, Throwable $failure): ResponseInterface
    {
        return BrowserTransport::error($response, $failure, new AccountErrorProjection());
    }

    /**
     * Issues a short-lived proof without authenticating or reading an account
     */
    public function csrf(IncomingRequest $request, ResponseInterface $response): ResponseInterface
    {
        $rejection = $this->rejectRead($request, $response);
        if ($rejection !== null) {
            return $rejection;
        }

        $nonce = self::nonce($request);
        if ($nonce === null) {
            return self::error($response, new InvalidInput());
        }

        if (preg_match('/\A[a-f0-9]{64}\z/', $nonce) !== 1) {
            $nonce = bin2hex(random_bytes(32));
            $cookie = new Cookie(self::NONCE, $nonce, [
                'prefix'   => '',
                'domain'   => '',
                'path'     => '/api/v1/auth',
                'secure'   => true,
                'httponly' => true,
                'samesite' => Cookie::SAMESITE_STRICT,
                'expires'  => 0
            ]);
            // The native cookie dispatcher checks the PHP hop, not the browser connection.
            $response->appendHeader('Set-Cookie', $cookie->toHeaderString());
        }

        $expires = time() + self::PROOF_LIFETIME;
        $digest = $this->digest($nonce, $expires);

        return BrowserTransport::success($response, ['proof' => "$expires.$digest", 'expires_at' => $expires]);
    }

    /**
     * Rejects a cookie-backed mutation without exact origin and a valid nonce-bound proof
     */
    public function rejectMutation(IncomingRequest $request, ResponseInterface $response): ?ResponseInterface
    {
        $rejection = $this->rejectBearerMutation($request, $response);
        if ($rejection !== null) {
            return $rejection;
        }

        $nonce = self::nonce($request);
        $proof = BrowserTransport::header($request, 'X-CSRF-Proof');
        if (
            $nonce === null || preg_match('/\A[a-f0-9]{64}\z/', $nonce) !== 1
            || $proof === null || preg_match('/\A([1-9][0-9]{0,9})\.([a-f0-9]{64})\z/', $proof, $parts) !== 1
        ) {
            return self::error($response, new PermissionDenied());
        }

        $expires = (int) $parts[1];
        $now = time();
        if (
            $expires <= $now || $expires > $now + self::PROOF_LIFETIME
            || !hash_equals($this->digest($nonce, $expires), $parts[2])
        ) {
            return self::error($response, new PermissionDenied());
        }

        return null;
    }

    /**
     * Checks same-origin admission when a separate native filter requires a Bearer credential
     */
    public function rejectBearerMutation(
        IncomingRequest $request,
        ResponseInterface $response,
        string $method = 'POST'
    ): ?ResponseInterface {
        return $this->rejectAdmission($request, $response, $method);
    }

    /**
     * Rejects reads with invalid admission or unexpected input
     */
    public function rejectRead(
        IncomingRequest $request,
        ResponseInterface $response,
        bool $allowQuery = false
    ): ?ResponseInterface {
        return $this->rejectAdmission($request, $response, 'GET', $allowQuery);
    }

    /**
     * Reads one nonce, distinguishing missing from ambiguous cookie input
     */
    private static function nonce(IncomingRequest $request): ?string
    {
        return self::cookie($request, self::NONCE);
    }

    /**
     * Creates the digest binding the configured origin, exact nonce and expiry
     */
    private function digest(#[SensitiveParameter] string $nonce, int $expires): string
    {
        return hash_hmac('sha256', "account-csrf-v1\n{$this->origin}\n$nonce\n$expires", $this->csrfKey);
    }

    /**
     * Requires account CSRF configuration before checking the browser request
     */
    private function rejectAdmission(
        IncomingRequest $request,
        ResponseInterface $response,
        string $method,
        bool $allowQuery = false
    ): ?ResponseInterface {
        if (preg_match('/\A[a-f0-9]{64}\z/', $this->csrfKey) !== 1) {
            return self::error($response, new ServiceUnavailable());
        }

        return BrowserTransport::reject($request, $response, $this->origin, $method, $allowQuery);
    }
}
