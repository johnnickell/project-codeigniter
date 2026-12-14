<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AccountReads;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Class AccountApi
 */
final class AccountApi extends BaseController
{
    /**
     * Returns the CSRF bootstrap response
     */
    public function csrf(): ResponseInterface
    {
        return service('accountReads')->csrf($this->incoming(), $this->response);
    }

    /**
     * Returns validation metadata for the requested public form
     */
    public function validation(string $form): ResponseInterface
    {
        return service('accountReads')->validation($this->incoming(), $this->response, $form);
    }

    /**
     * Checks a cookie-backed account mutation before reading credentials
     */
    public function mutate(string $action): ResponseInterface
    {
        try {
            $request = $this->incoming();
            $denied = service('accountReads')->rejectMutation($request, $this->response);

            return $denied ?? service('accountSessions')->mutate($action, $request, $this->response);
        } catch (Throwable $failure) {
            return AccountReads::error($this->response, $failure);
        }
    }

    /**
     * Returns the safe projection opened by native permission admission
     */
    public function me(): ResponseInterface
    {
        return service('accountPrincipal')->respond($this->incoming(), $this->response);
    }

    /**
     * Returns the admitted account's active-session page
     */
    public function ownedSessions(): ResponseInterface
    {
        return service('accountOwnedSessions')->list($this->incoming(), $this->response);
    }

    /**
     * Revokes the admitted account's selected non-current session
     */
    public function revokeOwnedSession(string $id): ResponseInterface
    {
        return service('accountOwnedSessions')->revoke($this->incoming(), $this->response, $id);
    }
}
