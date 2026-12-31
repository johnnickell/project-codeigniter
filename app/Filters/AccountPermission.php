<?php

declare(strict_types=1);

namespace App\Filters;

use App\Services\AccountReads;
use App\Services\BrowserTransport;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\AccountTransport;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Throwable;

/**
 * Class AccountPermission
 */
final class AccountPermission implements FilterInterface
{
    /**
     * Checks the registered native route through the released permission filter
     */
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        $response = service('response');
        try {
            if (!$request instanceof IncomingRequest) {
                throw new PermissionDenied();
            }
            $reads = service('accountReads');
            $method = $request->getMethod();
            $paged = $arguments === ['sessionPage'] || $arguments === ['usersPage'];
            $rejected = match ($method) {
                'POST', 'DELETE' => $reads->rejectBearerMutation($request, $response, $method),
                default => $reads->rejectRead($request, $response, $paged)
            };
            if ($rejected !== null) {
                return $rejected;
            }
            config(AccountTransport::class)->accessSigningKey();

            $denied = service('accountPermission')->before($request, $paged ? [] : $arguments);

            return $denied === null ? null : BrowserTransport::clientJson($denied);
        } catch (Throwable $failure) {
            return AccountReads::error($response, $failure);
        }
    }

    /**
     * Leaves the admitted response unchanged
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): null
    {
        return null;
    }
}
