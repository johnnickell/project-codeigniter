<?php

declare(strict_types=1);

namespace App\Services;

use App\Security\BrowserOrigin;
use CodeIgniter\HTTP\Header;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\Common\Adapter\Http\Error\SafeHttpErrorPolicy;
use Fight\Common\Adapter\Http\Error\SafeHttpProjector;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\ServiceUnavailable;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use Fight\Common\Domain\Type\Arrayable;
use SensitiveParameter;
use Throwable;

/**
 * Class BrowserTransport
 */
final class BrowserTransport
{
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
     * Checks the media type and bounds the JSON submission before decoding
     */
    public static function jsonBody(#[SensitiveParameter] IncomingRequest $request): string
    {
        $mediaType = strtolower(explode(';', self::header($request, 'Content-Type') ?? '', 2)[0]);
        $body = $request->getBody();
        if ($mediaType !== 'application/json' || !is_string($body) || strlen($body) > 4096) {
            throw new InvalidInput();
        }

        return $body;
    }

    /**
     * Checks native method and origin admission without trusting the forwarded scheme
     */
    public static function reject(
        IncomingRequest $request,
        ResponseInterface $response,
        string $origin,
        string $method,
        bool $allowQuery = false
    ): ?ResponseInterface {
        $authority = BrowserOrigin::authority($origin);
        if ($authority === null) {
            return self::error($response, new ServiceUnavailable());
        }

        $sentOrigin = self::header($request, 'Origin');
        $site = self::header($request, 'Sec-Fetch-Site');
        $mode = self::header($request, 'Sec-Fetch-Mode');
        if (
            self::header($request, 'Host') !== $authority
            || $request->getServer('REQUEST_METHOD') !== $method
            || ($sentOrigin !== $origin && ($sentOrigin !== '' || $method !== 'GET'))
            || !in_array($site, ['', 'same-origin'], true) || !in_array($mode, ['', 'cors', 'same-origin'], true)
            || $request->hasHeader('Access-Control-Request-Method')
        ) {
            return self::error($response, new PermissionDenied());
        }

        $target = $request->getServer('REQUEST_URI');
        if (
            (is_string($target) && !str_starts_with($target, '/'))
            || (!$allowQuery && ((is_string($target) && str_contains($target, '?'))
                || $request->getUri()->getQuery() !== ''))
            || ($method === 'GET' && ($request->hasHeader('Content-Type')
                || !in_array($request->getBody(), [null, ''], true)))
        ) {
            return self::error($response, new InvalidInput());
        }

        return null;
    }

    /**
     * Returns data in a top-level JSend object
     *
     * @phpstan-param array<string, mixed>|null $data
     */
    public static function success(ResponseInterface $response, ?array $data): ResponseInterface
    {
        $view = $data === null ? null : new readonly class ($data) implements Arrayable {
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
    public static function error(
        ResponseInterface $response,
        Throwable $failure,
        ?SafeHttpProjector $projector = null
    ): ResponseInterface {
        $policy = new SafeHttpErrorPolicy();
        $projection = $projector?->project($failure, $policy->status($failure));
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
}
