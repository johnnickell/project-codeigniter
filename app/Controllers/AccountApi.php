<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AccountReads;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use LogicException;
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
     * Checks the public reset request or submitted redemption before consuming JSON
     */
    public function recovery(string $action): ResponseInterface
    {
        try {
            $request = $this->incoming();
            $denied = service('accountReads')->rejectMutation($request, $this->response);
            if ($denied !== null) {
                return $denied;
            }
            $passwords = service('accountPasswords');

            return match ($action) {
                'request' => $passwords->request($request, $this->response),
                'complete' => $passwords->complete($request, $this->response),
                default => throw new LogicException('Unknown recovery mutation.')
            };
        } catch (Throwable $failure) {
            return AccountReads::error($this->response, $failure);
        }
    }

    /**
     * Changes the admitted account password after native permission admission
     */
    public function changePassword(): ResponseInterface
    {
        try {
            return service('accountPasswords')->change($this->incoming(), $this->response);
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
     * Returns the active native HTTP request
     */
    private function incoming(): IncomingRequest
    {
        if (!$this->request instanceof IncomingRequest) {
            throw new LogicException('Account routes require an incoming HTTP request.');
        }

        return $this->request;
    }
}
