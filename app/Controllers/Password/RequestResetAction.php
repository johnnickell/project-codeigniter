<?php

declare(strict_types=1);

namespace App\Controllers\Password;

use App\Controllers\BaseController;
use App\Services\AccountReads;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\RequestPasswordReset;
use Fight\Common\Application\Attribute\Validation;
use LogicException;
use Throwable;

/**
 * Class RequestResetAction
 */
final class RequestResetAction extends BaseController
{
    /**
     * Dispatches the checked email without disclosing eligibility or delivery
     */
    #[Validation('password_reset_request', rules: [
        ['field' => 'email', 'label' => 'Email', 'rules' => 'required|type[string]|min_length[1]|max_length[254]']
    ])]
    public function handle(): ResponseInterface
    {
        try {
            $input = service('passwordInputs')->take($this->incoming());
            if ($input['form'] !== 'password_reset_request') {
                throw new LogicException('Password form does not match the action.');
            }
        } catch (Throwable $failure) {
            return AccountReads::error($this->response, $failure);
        }
        try {
            service('fightSynchronousCommandBus')->execute(new RequestPasswordReset($input['email']));
        } catch (Throwable) {
            log_message('warning', 'A password reset request could not be confirmed.');
        }

        return AccountReads::success($this->response, ['accepted' => true]);
    }
}
