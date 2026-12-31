<?php

declare(strict_types=1);

namespace App\Controllers\Password;

use App\Controllers\BaseController;
use App\Services\AccountFormRules;
use App\Services\AccountReads;
use App\Services\AccountSessions;
use App\Services\BrowserTransport;
use App\Services\PasswordTrace;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Fight\AccessControl\Application\AccessControl\Authorization\Attribute\RequiresPermission;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
use Fight\AccessControl\Domain\AccessControl\User\Exception\CurrentPasswordMismatch;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\StateConflict;
use LogicException;
use Throwable;

/**
 * Class ChangePasswordAction
 */
final class ChangePasswordAction extends BaseController
{
    /**
     * Changes the admitted caller's password and retires the old refresh cookie on confirmed success
     */
    #[Validation('password_change', rules: [
        [
            'field' => 'current_password',
            'label' => 'Current password',
            'rules' => 'required|type[string]|min_length[1]|max_length[128]'
        ],
        ...AccountFormRules::NEW_PASSWORD
    ])]
    #[RequiresPermission('READ_SELF_ACCOUNT')]
    public function handle(): ResponseInterface
    {
        try {
            $request = $this->incoming();
            $input = service('passwordInputs')->take($request);
            if ($input['form'] !== 'password_change') {
                throw new LogicException('Password form does not match the action.');
            }
            $principal = service('accountContexts')->get($request)?->getAuthenticatedAuthority();
            if (!$principal instanceof AuthenticatedUserPrincipal) {
                throw new AuthenticationRequired();
            }
            PasswordTrace::withoutArguments(static function () use ($principal, $input): void {
                Services::accountPasswordManagement($principal)->changePassword(
                    $principal->getUserId(),
                    $input['current'],
                    $input['password']
                );
            });

            return BrowserTransport::success(AccountSessions::retireCookie($this->response), ['changed' => true]);
        } catch (CurrentPasswordMismatch) {
            return AccountReads::error($this->response, new StateConflict());
        } catch (Throwable $failure) {
            return AccountReads::error($this->response, $failure);
        }
    }
}
