<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Throttle\ThrottlerInterface;
use Fight\AccessControl\Adapter\Http\CodeIgniter\RequestContexts;
use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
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
final readonly class AccountPasswords
{
    /**
     * Constructs AccountPasswords
     *
     * @phpstan-param Closure(EmailAddress): void $requestReset
     * @phpstan-param Closure(?AuthenticatedUserPrincipal): PasswordManagement $passwords
     */
    public function __construct(
        private Closure $requestReset,
        private Closure $passwords,
        private RequestContexts $contexts,
        private ThrottlerInterface $throttler
    ) {
    }

    /**
     * Handles a structurally valid reset request without disclosing eligibility or delivery
     */
    public function request(IncomingRequest $request, ResponseInterface $response): ResponseInterface
    {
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
        try {
            if (
                $this->throttler->check('account_reset_request_total', 60, 60, 1)
                && $this->throttler->check('account_reset_request_'.hash('sha256', $email->canonical()), 3, 300, 1)
            ) {
                ($this->requestReset)($email);
            }
        } catch (Throwable) {
            log_message('warning', 'A password reset request could not be confirmed.');
        }

        return AccountReads::success($response, ['accepted' => true]);
    }

    /**
     * Handles submitted reset intent without touching the browser's refresh cookie
     */
    public function complete(IncomingRequest $request, ResponseInterface $response): ResponseInterface
    {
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
        if (!$this->throttler->check('account_reset_complete_total', 60, 60, 1)) {
            throw new AuthenticationRequired('Password reset rejected.');
        }
        ($this->passwords)(null)->resetPassword(UserId::fromString($id), $credential, $password);

        return AccountReads::success($response, ['completed' => true]);
    }

    /**
     * Changes only the admitted caller's password and retires the browser's old refresh cookie
     */
    public function change(IncomingRequest $request, ResponseInterface $response): ResponseInterface
    {
        $principal = $this->contexts->get($request)?->getAuthenticatedAuthority();
        if (!$principal instanceof AuthenticatedUserPrincipal) {
            throw new AuthenticationRequired();
        }
        $body = AccountSessions::payload($request);
        $current = $body['current_password'] ?? null;
        if (count($body) !== 3 || !is_string($current) || !AccountSessions::validPassword($current, 1)) {
            throw new InvalidInput();
        }
        $password = self::confirmedPassword($body);
        try {
            ($this->passwords)($principal)->changePassword($principal->getUserId(), $current, $password);
        } catch (CurrentPasswordMismatch) {
            return AccountReads::error($response, new StateConflict());
        }

        return AccountReads::success(AccountSessions::retireCookie($response), ['changed' => true]);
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
