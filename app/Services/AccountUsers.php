<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\AccessControl\Adapter\Http\CodeIgniter\RequestContexts;
use Fight\AccessControl\Application\AccessControl\User\QueryHandler\ListUsersHandler;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
use Fight\AccessControl\Domain\AccessControl\User\Command\DisableUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\EnableUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\RestoreUser;
use Fight\AccessControl\Domain\AccessControl\User\Query\ListUsers;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Throwable;

/**
 * Class AccountUsers
 */
final readonly class AccountUsers
{
    /**
     * Constructs AccountUsers
     *
     * @phpstan-param Closure(AuthenticatedUserPrincipal, DisableUser|EnableUser|RestoreUser): void $changeStatus
     */
    public function __construct(
        private RequestContexts $contexts,
        private UserRepository $users,
        private ListUsersHandler $listUsers,
        private UserDirectoryView $view,
        private Closure $changeStatus
    ) {
    }

    /**
     * Returns a sorted page from the admitted Users directory
     */
    public function list(IncomingRequest $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $this->principal($request);
            $target = $request->getServer('REQUEST_URI');
            $query = $request->getUri()->getQuery();
            if (is_string($target) && str_contains($target, '?')) {
                $query = explode('?', $target, 2)[1];
            }
            $list = new ListUsers(UserDirectoryView::pagination($query));
            $page = $this->listUsers->handle(QueryMessage::create($list));
            $data = $page->toArray();
            $data['records'] = array_map($this->view->present(...), $data['records']);

            return BrowserTransport::success($response, $data);
        } catch (Throwable $failure) {
            return AccountReads::error($response, $failure);
        }
    }

    /**
     * Returns one safe directory record after native read admission
     */
    public function detail(IncomingRequest $request, ResponseInterface $response, string $id): ResponseInterface
    {
        try {
            $this->principal($request);
            $user = $this->users->getById(UserStatusIntent::userId($id)) ?? throw new ResourceNotFound();

            return BrowserTransport::success($response, $this->view->present(UserView::fromUser($user)));
        } catch (Throwable $failure) {
            return AccountReads::error($response, $failure);
        }
    }

    /**
     * Dispatches a confirmed status operation after separate native action admission
     */
    public function change(
        IncomingRequest $request,
        ResponseInterface $response,
        string $id,
        string $operation
    ): ResponseInterface {
        try {
            $principal = $this->principal($request);
            $target = UserStatusIntent::userId($id);
            if ($target->equals($principal->getUserId())) {
                throw new PermissionDenied();
            }
            if (BrowserTransport::header($request, 'Content-Type') !== 'application/json') {
                throw new InvalidInput();
            }
            ($this->changeStatus)($principal, UserStatusIntent::command(
                $operation,
                $principal->getUserId(),
                $target,
                $request->getBody() ?? ''
            ));

            return BrowserTransport::success($response, null);
        } catch (Throwable $failure) {
            return AccountReads::error($response, $failure);
        }
    }

    /**
     * Reads only the principal admitted for this native request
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
