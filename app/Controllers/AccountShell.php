<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AccountReads;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Symfony\Component\HttpFoundation\AcceptHeader;

/**
 * Class AccountShell
 */
final class AccountShell extends BaseController
{
    /**
     * Renders the shell unless the caller explicitly prefers JSON to HTML
     */
    public function index(): ResponseInterface
    {
        $response = $this->response->setContentType('text/html')->setHeader('Vary', 'Accept');
        $accept = AcceptHeader::fromString($this->request->getHeaderLine('Accept'));
        $json = $accept->get('application/json');
        $htmlQuality = $accept->get($response->getHeaderLine('Content-Type'))?->getQuality() ?? 0.0;
        if (
            $json !== null && strtolower($json->getValue()) === 'application/json'
            && $json->getQuality() > max(0.0, $htmlQuality)
        ) {
            return AccountReads::error($response, new ResourceNotFound());
        }

        return $response
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('Referrer-Policy', 'no-referrer')
            ->setHeader(
                'Content-Security-Policy',
                "default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; object-src 'none'"
            )
            ->setBody(view('account_shell'));
    }
}
