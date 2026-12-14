<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Class UsersApi
 */
final class UsersApi extends BaseController
{
    /**
     * Returns the current Users page
     */
    public function index(): ResponseInterface
    {
        return service('accountUsers')->list($this->incoming(), $this->response);
    }

    /**
     * Returns one User's safe details
     */
    public function detail(string $id): ResponseInterface
    {
        return service('accountUsers')->detail($this->incoming(), $this->response, $id);
    }

    /**
     * Changes the target's account status using the admitted operation
     */
    public function change(string $id, string $operation): ResponseInterface
    {
        return service('accountUsers')->change($this->incoming(), $this->response, $id, $operation);
    }
}
