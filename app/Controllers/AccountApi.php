<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AccountFormRules;
use App\Services\AccountReads;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\Common\Application\Attribute\Validation;
use ReflectionMethod;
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
     * Starts a session with the supplied credentials
     */
    #[Validation('login', rules: [
        AccountFormRules::EMAIL,
        [
            'field' => 'password',
            'label' => 'Password',
            'rules' => 'required|type[string]|min_length[1]|max_length[128]'
        ],
        ['field' => 'remember', 'label' => 'Remember', 'rules' => 'required|type[bool]', 'serverOnly' => true]
    ])]
    public function login(): ResponseInterface
    {
        return $this->mutate(__FUNCTION__);
    }

    /**
     * Starts a session for the invited account after activation
     */
    #[Validation('invitation_activation', rules: [...AccountFormRules::CREDENTIAL, ...AccountFormRules::NEW_PASSWORD])]
    public function activate(): ResponseInterface
    {
        return $this->mutate(__FUNCTION__);
    }

    /**
     * Checks a cookie-backed account mutation before reading credentials
     */
    public function mutate(string $action): ResponseInterface
    {
        try {
            $request = $this->incoming();
            $denied = service('accountReads')->rejectMutation($request, $this->response);

            if ($denied !== null) {
                return $denied;
            }
            $validation = null;
            if (in_array($action, ['login', 'activate'], true)) {
                $method = new ReflectionMethod($this, $action);
                $validation = $method->getAttributes(Validation::class)[0]->newInstance();
            }

            return service('accountSessions')->mutate($action, $request, $this->response, $validation);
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
