<?php

declare(strict_types=1);

namespace App\Filters;

use App\Services\AccountReads;
use App\Services\AccountValidation;
use App\Services\BrowserTransport;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\AccountTransport;
use Fight\AccessControl\Adapter\Http\CodeIgniter\MatchedAction;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\AdmissionMode;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\PermissionDeclaration;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\PermissionRequirements;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;
use SensitiveParameter;
use Throwable;

/**
 * Class PasswordAction
 */
final class PasswordAction implements FilterInterface
{
    /**
     * Checks admission for the matched action and publishes only validated use-case inputs
     */
    public function before(#[SensitiveParameter] RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        $response = service('response');
        try {
            if (!$request instanceof IncomingRequest) {
                throw new LogicException('Password admission requires an incoming request.');
            }
            $validation = $this->declaredValidation($arguments);
            if ($validation->formName() === 'password_change') {
                $denied = service('accountPermissionFilter')->before($request);
                if ($denied !== null) {
                    return $denied;
                }
                $principal = service('accountContexts')->get($request)?->getAuthenticatedAuthority();
                if (!$principal instanceof AuthenticatedUserPrincipal) {
                    throw new AuthenticationRequired();
                }
            } else {
                $denied = service('accountReads')->rejectMutation($request, $response);
                if ($denied !== null) {
                    return $denied;
                }
            }
            $input = AccountValidation::passwordInput($validation, $request);
            if ($input['form'] === 'password_reset_request' && !$this->admitsResetDispatch($input['email'])) {
                return BrowserTransport::success($response, ['accepted' => true]);
            }
            if (
                $input['form'] === 'password_reset_completion'
                && !service('throttler')->check('account_reset_complete_total', 60, 60, 1)
            ) {
                throw new AuthenticationRequired('Password reset rejected.');
            }
            service('passwordInputs')->publish($request, $input);

            return null;
        } catch (Throwable $failure) {
            return AccountReads::error($response, $failure);
        }
    }

    /**
     * Leaves the action response unchanged
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): null
    {
        return null;
    }

    /**
     * Checks the selected method's form and admission declarations against its explicit route
     *
     * @param list<string>|null $arguments
     */
    private function declaredValidation(?array $arguments): Validation
    {
        $form = $arguments[0] ?? null;
        $protected = $form === 'password_change';
        if (
            !in_array($form, ['password_reset_request', 'password_reset_completion', 'password_change'], true)
            || count($arguments ?? []) !== ($protected ? 2 : 1)
        ) {
            throw new LogicException('Invalid password route configuration.');
        }
        $router = service('router');
        $action = MatchedAction::fromRouter($router);
        $validations = [];
        foreach ($action->getDeclarations() as $site) {
            array_push($validations, ...$site->getAttributes(Validation::class));
        }
        if (count($validations) !== 1) {
            throw new LogicException('Exactly one password validation declaration is required.');
        }
        $validation = $validations[0]->newInstance();
        if ($validation->formName() !== $form || $validation->rules() === []) {
            throw new LogicException('Invalid password validation declaration.');
        }
        /** @var array<string, mixed>|null $options */
        $options = $router->getMatchedRouteOptions();
        $route = $options[PermissionDeclaration::class] ?? null;
        if (
            ($protected && array_key_exists(PermissionDeclaration::class, $options ?? []))
            || (!$protected && (
                !$route instanceof PermissionDeclaration || $route->getMode() !== AdmissionMode::PUBLIC
            ))
        ) {
            throw new LogicException('Invalid password admission declaration.');
        }
        $declaration = (new PermissionRequirements($action, $route))->getDeclaration($action);
        if (
            $protected && (
                $declaration?->getMode() !== AdmissionMode::PROTECTED || count($declaration->getRequirements()) !== 1
                || $declaration->getRequirements()[0]->toString() !== $arguments[1]
            )
        ) {
            throw new LogicException('Invalid password change permission.');
        }

        return $validation;
    }

    /**
     * Checks the existing throttles and non-throwing local delivery readiness
     */
    private function admitsResetDispatch(EmailAddress $email): bool
    {
        try {
            $throttler = service('throttler');

            return $throttler->check('account_reset_request_total', 60, 60, 1)
                && $throttler->check('account_reset_request_'.hash('sha256', $email->canonical()), 3, 300, 1)
                && config(AccountTransport::class)->canStageLocalPasswordResets();
        } catch (Throwable) {
            log_message('warning', 'A password reset request could not be confirmed.');

            return false;
        }
    }
}
