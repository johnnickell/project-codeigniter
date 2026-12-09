<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Class AccountShell
 */
final class AccountShell extends BaseController
{
    /**
     * Renders the account shell without granting account access
     */
    public function index(): ResponseInterface
    {
        return $this->response
            ->setContentType('text/html')
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('Referrer-Policy', 'no-referrer')
            ->setHeader(
                'Content-Security-Policy',
                "default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; object-src 'none'"
            )
            ->setBody(view('account_shell'));
    }
}
