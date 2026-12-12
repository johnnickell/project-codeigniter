<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\Common\Application\Attribute\Validation;

/**
 * Class IncompletePasswordAction
 */
final class IncompletePasswordAction extends BaseController
{
    /**
     * Returns a distinct response if a misconfigured route runs the action
     */
    #[Validation('password_reset_request', rules: [
        ['field' => 'email', 'label' => 'Email', 'rules' => 'required|type[string]']
    ])]
    public function handle(): ResponseInterface
    {
        return $this->response->setStatusCode(204);
    }
}
