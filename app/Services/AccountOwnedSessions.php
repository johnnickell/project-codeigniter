<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\AccessControl\Adapter\Http\CodeIgniter\RequestContexts;
use Fight\AccessControl\Application\AccessControl\RefreshSession\QueryHandler\ListActiveSessionsHandler;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Command\RevokeSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Query\ListActiveSessions;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Throwable;

/**
 * Class AccountOwnedSessions
 */
final readonly class AccountOwnedSessions
{
    /**
     * Constructs AccountOwnedSessions
     */
    public function __construct(
        private RequestContexts $contexts,
        private ListActiveSessionsHandler $listSessions,
        private RefreshSessionRepository $sessions,
        private SynchronousCommandBus $commands
    ) {
    }

    /**
     * Runs the active-session query for the admitted account only
     */
    public function list(IncomingRequest $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $principal = $this->principal($request);
            $target = $request->getServer('REQUEST_URI');
            $query = $request->getUri()->getQuery();
            if (is_string($target) && str_contains($target, '?')) {
                $query = explode('?', $target, 2)[1];
            }
            $page = $this->listSessions->handle(QueryMessage::create(new ListActiveSessions(
                $principal->getUserId(),
                $principal->getUserId(),
                $principal->getRefreshSessionId(),
                OwnedSessionView::pagination($query)
            )));

            return BrowserTransport::success($response, OwnedSessionView::present($page));
        } catch (Throwable $failure) {
            return AccountReads::error($response, $failure);
        }
    }

    /**
     * Verifies self scope before issuing the released conditional revoke command
     */
    public function revoke(IncomingRequest $request, ResponseInterface $response, string $id): ResponseInterface
    {
        try {
            $principal = $this->principal($request);
            $body = $request->getBody() ?? '';
            $sessionIdPattern = '/\A[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/';
            if (
                BrowserTransport::header($request, 'Content-Type') !== 'application/json'
                || strlen($body) > 32 || preg_match('/\A[ \t\r\n]*\{[ \t\r\n]*\}[ \t\r\n]*\z/', $body) !== 1
                || preg_match($sessionIdPattern, $id) !== 1
            ) {
                throw new InvalidInput();
            }
            $targetId = RefreshSessionId::fromString($id);
            if ($targetId->equals($principal->getRefreshSessionId())) {
                return BrowserTransport::clientJson($response->setStatusCode(409)->setJSON([
                    'status' => 'fail',
                    'data'   => ['message' => 'Use Logout for the current session.', 'intent' => 'use_logout']
                ]));
            }
            $target = $this->sessions->getById($targetId);
            if (
                $target === null || !$target->getUserId()->equals($principal->getUserId())
                || $target->getAuthenticationVersion() !== $principal->getAuthenticationVersion()
            ) {
                throw new ResourceNotFound();
            }
            $this->commands->execute(new RevokeSession(
                $principal->getUserId(),
                $principal->getRefreshSessionId(),
                $targetId
            ));

            return BrowserTransport::success($response, null);
        } catch (Throwable $failure) {
            return AccountReads::error($response, $failure);
        }
    }

    /**
     * Reads only the authority published for this native request
     */
    private function principal(IncomingRequest $request): AuthenticatedUserPrincipal
    {
        $principal = $this->contexts->get($request)?->getAuthenticatedAuthority();
        if (!$principal instanceof AuthenticatedUserPrincipal) {
            throw new AuthenticationRequired();
        }

        return $principal;
    }
}
