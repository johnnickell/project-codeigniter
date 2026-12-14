<?php

declare(strict_types=1);

namespace App\Persistence;

use CodeIgniter\Database\BaseConnection;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthenticationContext;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthoritativePrincipalResolver;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
use Fight\AccessControl\Domain\AccessControl\Authorization\Exception\PrincipalResolutionException;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\StateConflict;
use RuntimeException;

/**
 * Class AccountUserLifecycleFence
 */
final readonly class AccountUserLifecycleFence
{
    /**
     * Constructs AccountUserLifecycleFence
     *
     * @phpstan-param BaseConnection<*, *> $db
     */
    public function __construct(
        private BaseConnection $db,
        private AuthoritativePrincipalResolver $resolver,
        private AuthenticatedUserPrincipal $admitted,
        private PermissionName $permission
    ) {
    }

    /**
     * Verifies current authority under write locks inside the handler's transaction before touching the target
     */
    public function lock(AccountUserStore $users, UserId $id): ?User
    {
        $actor = $this->admitted->getUserId();
        if ($actor->equals($id)) {
            throw new PermissionDenied();
        }
        $session = $this->admitted->getRefreshSessionId();
        $users->lockRecoveryUser($actor);
        if (
            !$this->db->table('account_sessions')->where('id', $session->toString())
            ->set('revision', 'revision', false)->update()
        ) {
            throw new RuntimeException('Could not lock the admitted administrator session.');
        }
        try {
            $current = $this->resolver->resolve(new AuthenticationContext(
                $actor,
                $session,
                $this->admitted->getAuthenticationVersion()
            ));
        } catch (PrincipalResolutionException) {
            throw new AuthenticationRequired();
        }
        if (!$current->hasPermission($this->permission)) {
            throw new PermissionDenied();
        }
        $target = $users->lockRecoveryUser($id);
        if (
            $this->permission->toString() === AccountPermissions::DISABLE_USERS
            && $target?->hasRole(RoleId::fromString(AccountPolicy::ROLE_ID))
        ) {
            // The current schema's unique role_id allows only one managed Super Admin assignment.
            throw new StateConflict();
        }

        return $target;
    }
}
