<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Class AccountShell
 */
final class AccountShell extends BaseController
{
    /**
     * Renders the public reset completion screen
     */
    public function resetCompletion(): ResponseInterface
    {
        return $this->index('reset-password/complete');
    }

    /**
     * Renders the protected browser's credential-free shell
     */
    public function passwordChange(): ResponseInterface
    {
        return $this->index('account/password');
    }

    /**
     * Renders the account shell without granting account access
     */
    public function index(string $screen): ResponseInterface
    {
        // The native router trims slashes, but React and the fragment handoff use the exact browser path.
        $target = $this->request->getServer('REQUEST_URI');
        if (!is_string($target) || explode('?', $target, 2)[0] !== '/'.$screen) {
            throw PageNotFoundException::forPageNotFound();
        }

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
