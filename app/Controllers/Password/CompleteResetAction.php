<?php

declare(strict_types=1);

namespace App\Controllers\Password;

use App\Controllers\BaseController;
use App\Services\AccountReads;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Fight\Common\Application\Attribute\Validation;
use LogicException;
use Throwable;

/**
 * Class CompleteResetAction
 */
final class CompleteResetAction extends BaseController
{
    /**
     * Completes an admitted reset without touching the browser's refresh cookie
     */
    #[Validation('password_reset_completion', rules: [
        [
            'field' => 'user_id',
            'label' => 'User',
            'rules' => 'required|type[string]|match[/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/]'
        ],
        [
            'field' => 'credential',
            'label' => 'Credential',
            'rules' => 'required|type[string]|match[/\A[0-9a-f]{64}\z/]'
        ],
        [
            'field' => 'password',
            'label' => 'Password',
            'rules' => 'required|type[string]|min_length[8]|max_length[128]'
        ],
        [
            'field' => 'password_confirmation',
            'label' => 'Password confirmation',
            'rules' => 'required|type[string]|same[password]'
        ]
    ])]
    public function handle(): ResponseInterface
    {
        try {
            $input = service('passwordInputs')->take($this->incoming());
            if ($input['form'] !== 'password_reset_completion') {
                throw new LogicException('Password form does not match the action.');
            }
            Services::accountPasswordManagement()->resetPassword(
                $input['user'],
                $input['credential'],
                $input['password']
            );

            return AccountReads::success($this->response, ['completed' => true]);
        } catch (Throwable $failure) {
            return AccountReads::error($this->response, $failure);
        }
    }
}
