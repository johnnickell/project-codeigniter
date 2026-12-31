<?php

declare(strict_types=1);

namespace App\Services;

use App\Security\AccountOrigin;
use CodeIgniter\Cookie\Cookie;
use CodeIgniter\HTTP\Header;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\Common\Adapter\Http\Error\SafeHttpErrorPolicy;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\ServiceUnavailable;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use Fight\Common\Domain\Type\Arrayable;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Class AccountReads
 *
 * @phpstan-type FormMetadata array{fields: array<string, array{rules: list<array{message: string}>}>}
 */
final readonly class AccountReads
{
    public const string VALIDATION_DIRECTORY = __DIR__.'/../Validation';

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
        $cookies = self::header($request, 'Cookie');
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
     * Reads a single unambiguous native header
     */
    public static function header(IncomingRequest $request, string $name): ?string
    {
        $header = $request->header($name);
        if ($header === null) {
            return '';
        }
        $value = $header instanceof Header ? $header->getValue() : null;

        return is_string($value) && $value !== '' && !str_contains($value, ',') ? $value : null;
    }

    /**
     * Returns data in a top-level JSend object
     *
     * @phpstan-param array<string, mixed>|null $data
     */
    public static function success(ResponseInterface $response, ?array $data): ResponseInterface
    {
        if ($data === null) {
            return self::clientJson($response->setJSON(JSendEnvelope::success()->toArray()));
        }
        $view = new readonly class ($data) implements Arrayable {
            /**
             * Constructs the response projection
             *
             * @param array<string, mixed> $data
             */
            public function __construct(private array $data)
            {
            }

            /**
             * Returns the safe response fields
             *
             * @return array<string, mixed>
             */
            public function toArray(): array
            {
                return $this->data;
            }
        };

        return self::clientJson($response->setJSON(JSendEnvelope::success($view)->toArray()));
    }

    /**
     * Returns a fixed error without reporting private request data
     */
    public static function error(ResponseInterface $response, Throwable $failure): ResponseInterface
    {
        $policy = new SafeHttpErrorPolicy();
        $projection = (new AccountErrorProjection())->project($failure, $policy->status($failure));
        [$status, $envelope, $headers] = $policy->present($failure, $projection);
        foreach ($headers as $name => $value) {
            $response->setHeader($name, $value);
        }

        return self::clientJson($response->setStatusCode($status)->setJSON($envelope->toArray()));
    }

    /**
     * Applies the exact JSON and no-store headers required by the released client
     */
    public static function clientJson(ResponseInterface $response): ResponseInterface
    {
        return $response->removeHeader('Cache-Control')
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('Content-Type', 'application/json');
    }

    /**
     * Reads a named form from the checked, packaged export
     *
     * @return FormMetadata|null
     */
    public static function formMetadata(string $form): ?array
    {
        if (preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $form) !== 1) {
            return null;
        }
        $path = self::VALIDATION_DIRECTORY.'/'.$form.'.validations.json';
        if (!is_file($path)) {
            return null;
        }
        $json = file_get_contents($path);
        if ($json === false) {
            throw new RuntimeException('Cannot read packaged form metadata.');
        }

        /** @var FormMetadata $metadata */
        $metadata = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return $metadata;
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

        return self::success($response, ['proof' => "$expires.$digest", 'expires_at' => $expires]);
    }

    /**
     * Returns public form metadata for the account flows in this slice
     */
    public function validation(IncomingRequest $request, ResponseInterface $response, string $form): ResponseInterface
    {
        $rejection = $this->rejectRead($request, $response);
        if ($rejection !== null) {
            return $rejection;
        }

        $schema = self::formMetadata($form);

        if ($schema === null) {
            return self::error($response, new ResourceNotFound());
        }

        return self::success($response, $schema);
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
        $proof = self::header($request, 'X-CSRF-Proof');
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
        $rejection = $this->rejectAdmission($request, $response, $method);

        return $rejection ?? (self::unexpectedTarget($request) ? self::error($response, new InvalidInput()) : null);
    }

    /**
     * Rejects reads with invalid admission or unexpected input
     */
    public function rejectRead(
        IncomingRequest $request,
        ResponseInterface $response,
        bool $allowQuery = false
    ): ?ResponseInterface {
        $rejection = $this->rejectAdmission($request, $response, 'GET');
        if ($rejection !== null) {
            return $rejection;
        }
        if (
            self::unexpectedTarget($request, $allowQuery) || $request->hasHeader('Content-Type')
            || !in_array($request->getBody(), [null, ''], true)
        ) {
            return self::error($response, new InvalidInput());
        }

        return null;
    }

    /**
     * Reads one nonce, distinguishing missing from ambiguous cookie input
     */
    private static function nonce(IncomingRequest $request): ?string
    {
        return self::cookie($request, self::NONCE);
    }

    /**
     * Checks for absolute request targets or query parameters on account requests
     */
    private static function unexpectedTarget(IncomingRequest $request, bool $allowQuery = false): bool
    {
        $target = $request->getServer('REQUEST_URI');

        return (is_string($target) && !str_starts_with($target, '/'))
            || (!$allowQuery && ((is_string($target) && str_contains($target, '?'))
                || $request->getUri()->getQuery() !== ''));
    }

    /**
     * Creates the digest binding the configured origin, exact nonce and expiry
     */
    private function digest(#[SensitiveParameter] string $nonce, int $expires): string
    {
        return hash_hmac('sha256', "account-csrf-v1\n{$this->origin}\n$nonce\n$expires", $this->csrfKey);
    }

    /**
     * Checks native method and origin admission without trusting a forwarded scheme
     */
    private function rejectAdmission(
        IncomingRequest $request,
        ResponseInterface $response,
        string $method
    ): ?ResponseInterface {
        $authority = AccountOrigin::authority($this->origin);
        if ($authority === null || preg_match('/\A[a-f0-9]{64}\z/', $this->csrfKey) !== 1) {
            return self::error($response, new ServiceUnavailable());
        }

        // The gateway terminates browser TLS; this hop does not use a forwarded scheme for admission.
        $origin = self::header($request, 'Origin');
        $site = self::header($request, 'Sec-Fetch-Site');
        $mode = self::header($request, 'Sec-Fetch-Mode');
        if (
            self::header($request, 'Host') !== $authority
            || $request->getServer('REQUEST_METHOD') !== $method
            || ($origin !== $this->origin && ($origin !== '' || $method !== 'GET'))
            || !in_array($site, ['', 'same-origin'], true) || !in_array($mode, ['', 'cors', 'same-origin'], true)
            || $request->hasHeader('Access-Control-Request-Method')
        ) {
            return self::error($response, new PermissionDenied());
        }

        return null;
    }
}
