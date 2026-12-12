<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AccountReads;
use App\Services\AccountSessions;
use CodeIgniter\HTTP\ResponseInterface;
use Config\AccountTransport;
use Config\Services;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\RequestPasswordReset;
use Fight\AccessControl\Domain\AccessControl\User\Exception\CurrentPasswordMismatch;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use SensitiveParameter;
use Throwable;

/**
 * Class AccountPasswords
 */
final class AccountPasswords extends BaseController
{
    /**
     * Dispatches a checked reset request without disclosing eligibility or delivery
     */
    public function requestReset(): ResponseInterface
    {
        try {
            $request = $this->incoming();
            $denied = service('accountReads')->rejectMutation($request, $this->response);
            if ($denied !== null) {
                return $denied;
            }
            $body = AccountSessions::payload($request);
            $value = $body['email'] ?? null;
            if (count($body) !== 1 || !is_string($value) || $value === '' || strlen($value) > 254) {
                throw new InvalidInput();
            }
            try {
                $email = EmailAddress::fromString($value);
            } catch (DomainException) {
                throw new InvalidInput();
            }
        } catch (Throwable $failure) {
            return AccountReads::error($this->response, $failure);
        }
        try {
            $throttler = service('throttler');
            if (
                $throttler->check('account_reset_request_total', 60, 60, 1)
                && $throttler->check('account_reset_request_'.hash('sha256', $email->canonical()), 3, 300, 1)
                && config(AccountTransport::class)->configuredLocalResetKey() !== null
            ) {
                service('fightSynchronousCommandBus')->execute(new RequestPasswordReset($email));
            }
        } catch (Throwable) {
            log_message('warning', 'A password reset request could not be confirmed.');
        }

        return AccountReads::success($this->response, ['accepted' => true]);
    }

    /**
     * Completes admitted reset intent without touching the browser's refresh cookie
     */
    public function completeReset(): ResponseInterface
    {
        try {
            $request = $this->incoming();
            $denied = service('accountReads')->rejectMutation($request, $this->response);
            if ($denied !== null) {
                return $denied;
            }
            $body = AccountSessions::payload($request);
            $id = $body['user_id'] ?? null;
            $credential = $body['credential'] ?? null;
            if (
                count($body) !== 4 || !is_string($id)
                || preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/', $id) !== 1
                || !is_string($credential) || preg_match('/\A[0-9a-f]{64}\z/', $credential) !== 1
            ) {
                throw new InvalidInput();
            }
            $password = self::confirmedPassword($body);
            if (!service('throttler')->check('account_reset_complete_total', 60, 60, 1)) {
                throw new AuthenticationRequired('Password reset rejected.');
            }
            Services::accountPasswordManagement()->resetPassword(UserId::fromString($id), $credential, $password);

            return AccountReads::success($this->response, ['completed' => true]);
        } catch (Throwable $failure) {
            return AccountReads::error($this->response, $failure);
        }
    }

    /**
     * Changes only the admitted caller's password and retires the browser's old refresh cookie
     */
    public function changePassword(): ResponseInterface
    {
        try {
            $request = $this->incoming();
            $principal = service('accountContexts')->get($request)?->getAuthenticatedAuthority();
            if (!$principal instanceof AuthenticatedUserPrincipal) {
                throw new AuthenticationRequired();
            }
            $body = AccountSessions::payload($request);
            $current = $body['current_password'] ?? null;
            if (count($body) !== 3 || !is_string($current) || !AccountSessions::validPassword($current, 1)) {
                throw new InvalidInput();
            }
            $password = self::confirmedPassword($body);
            $passwords = Services::accountPasswordManagement($principal);
            $passwords->changePassword($principal->getUserId(), $current, $password);

            return AccountReads::success(AccountSessions::retireCookie($this->response), ['changed' => true]);
        } catch (CurrentPasswordMismatch) {
            return AccountReads::error($this->response, new StateConflict());
        } catch (Throwable $failure) {
            return AccountReads::error($this->response, $failure);
        }
    }

    /**
     * Returns the checked new password without truncation or normalization
     *
     * @param array<string, mixed> $body
     */
    private static function confirmedPassword(#[SensitiveParameter] array $body): string
    {
        $password = $body['password'] ?? null;
        if (
            !is_string($password) || !AccountSessions::validPassword($password, 8)
            || ($body['password_confirmation'] ?? null) !== $password
        ) {
            throw new InvalidInput();
        }

        return $password;
    }
}
