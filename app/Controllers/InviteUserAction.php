<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AccountFormRules;
use App\Services\AccountReads;
use App\Services\AccountValidation;
use App\Services\BrowserTransport;
use CodeIgniter\HTTP\ResponseInterface;
use Config\AccountTransport;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Validation\Data\JsonObjectDecoder;
use ReflectionMethod;
use Throwable;

/**
 * Class InviteUserAction
 */
final class InviteUserAction extends BaseController
{
    /**
     * Records one ordinary invitation without asserting delivery
     */
    #[Validation('user_invitation', rules: [AccountFormRules::EMAIL])]
    public function handle(): ResponseInterface
    {
        try {
            $request = $this->incoming();
            $principal = service('accountContexts')->get($request)?->getAuthenticatedAuthority();
            if (!$principal instanceof AuthenticatedUserPrincipal) {
                throw new AuthenticationRequired();
            }
            $method = new ReflectionMethod($this, __FUNCTION__);
            $validation = $method->getAttributes(Validation::class)[0]->newInstance();
            $body = JsonObjectDecoder::decode(BrowserTransport::jsonBody($request));
            $email = AccountValidation::declaredEmail(AccountValidation::declaredInput($validation, $body));
            config(AccountTransport::class)->activationEncryptionKey();
            $id = UserId::generate();
            $command = new InvitePendingUser($principal->getUserId(), $id, $email);
            $bus = service('fightSynchronousCommandBus');
        } catch (Throwable $failure) {
            return AccountReads::error($this->response, $failure);
        }

        try {
            $bus->execute($command);
        } catch (StateConflict $failure) {
            return AccountReads::error($this->response, $failure);
        } catch (Throwable) {
            log_message('error', 'User invitation outcome could not be confirmed.');

            return BrowserTransport::clientJson($this->response->setStatusCode(500)->setJSON([
                'status'  => 'error',
                'message' => 'The invitation may have been recorded. Do not retry without checking its status.',
                'data'    => ['user_id' => $id->toString()]
            ]));
        }

        return BrowserTransport::success($this->response->setStatusCode(201), ['user_id' => $id->toString()]);
    }
}
