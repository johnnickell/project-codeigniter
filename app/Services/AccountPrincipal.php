<?php

declare(strict_types=1);

namespace App\Services;

use App\Persistence\AccountUserStore;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use Fight\AccessControl\Adapter\Http\CodeIgniter\RequestContexts;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
use Fight\AccessControl\Domain\AccessControl\Authorization\PrincipalPermission;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Throwable;

/**
 * Class AccountPrincipal
 */
final readonly class AccountPrincipal
{
    /**
     * Constructs AccountPrincipal
     */
    public function __construct(private RequestContexts $contexts, private AccountUserStore $users)
    {
    }

    /**
     * Returns only the current admitted caller's safe browser projection
     */
    public function respond(IncomingRequest $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $principal = $this->contexts->get($request)?->getAuthenticatedAuthority();
            if (!$principal instanceof AuthenticatedUserPrincipal) {
                throw new AuthenticationRequired();
            }
            $user = $this->users->getById($principal->getUserId());
            if (
                $user === null || $user->getState() !== UserState::ACTIVE
                || $user->getAuthenticationVersion() !== $principal->getAuthenticationVersion()
            ) {
                throw new AuthenticationRequired();
            }

            $administrator = $principal->hasRole(RoleName::fromString(Role::SUPER_ADMIN_NAME));

            return BrowserTransport::success($response, [
                'user_id'     => $user->getId()->toString(),
                'email'       => $user->getEmail()->canonical(),
                'roles'       => $administrator ? ['ROLE_SUPER_ADMIN'] : [],
                'permissions' => array_map(
                    static fn (PrincipalPermission $permission): string => $permission->getName()->toString(),
                    $principal->getPermissions()
                )
            ]);
        } catch (Throwable $failure) {
            return AccountReads::error($response, $failure);
        }
    }
}
