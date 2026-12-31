<?php

declare(strict_types=1);

namespace App\Controllers\Password;

use App\Controllers\BaseController;
use App\Services\AccountFormRules;
use App\Services\AccountReads;
use App\Services\BrowserTransport;
use App\Services\PasswordTrace;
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
        ...AccountFormRules::CREDENTIAL,
        ...AccountFormRules::NEW_PASSWORD
    ])]
    public function handle(): ResponseInterface
    {
        try {
            $input = service('passwordInputs')->take($this->incoming());
            if ($input['form'] !== 'password_reset_completion') {
                throw new LogicException('Password form does not match the action.');
            }
            PasswordTrace::withoutArguments(static function () use ($input): void {
                Services::accountPasswordManagement()->resetPassword(
                    $input['user'],
                    $input['credential'],
                    $input['password']
                );
            });

            return BrowserTransport::success($this->response, ['completed' => true]);
        } catch (Throwable $failure) {
            return AccountReads::error($this->response, $failure);
        }
    }
}
