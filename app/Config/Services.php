<?php

declare(strict_types=1);

namespace Config;

use App\Delivery\PrivateAccountMailbox;
use App\Delivery\PrivateInvitationCapture;
use App\Delivery\PrivatePasswordResetCapture;
use App\Filters\AccountPermission;
use App\Persistence\AccountActivationStore;
use App\Persistence\AccountBootstrapEvidence;
use App\Persistence\AccountLifecycleAudit;
use App\Persistence\AccountPasswordResetStore;
use App\Persistence\AccountPermissions;
use App\Persistence\AccountPolicy;
use App\Persistence\AccountRoles;
use App\Persistence\AccountSessionStore;
use App\Persistence\AccountUserLifecycleFence;
use App\Persistence\AccountUserStore;
use App\Security\AccountBearer;
use App\Security\AccountLoginThrottle;
use App\Security\AccountRefreshCredentials;
use App\Security\BrowserOrigin;
use App\Security\InvitationSecrets;
use App\Security\PasswordResetSecrets;
use App\Services\AccountClock;
use App\Services\AccountErrorProjection;
use App\Services\AccountOwnedSessions;
use App\Services\AccountPrincipal;
use App\Services\AccountReads;
use App\Services\AccountResetDelivery;
use App\Services\AccountSessions;
use App\Services\AccountUsers;
use App\Services\BrowserTransport;
use App\Services\PasswordInputs;
use App\Services\StarterGreeting;
use App\Services\UserDirectoryView;
use CodeIgniter\Config\BaseService;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Router\Router;
use CodeIgniter\Validation\ValidationInterface;
use DateInterval;
use Fight\AccessControl\Adapter\Http\CodeIgniter\PermissionFilter;
use Fight\AccessControl\Adapter\Http\CodeIgniter\RequestAuthentication;
use Fight\AccessControl\Adapter\Http\CodeIgniter\RequestContexts;
use Fight\AccessControl\Adapter\Http\CodeIgniter\SafeErrorResponder;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\DeliverUserInvitationHandler;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\ResendInvitationDeliveryHandler;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\RetryInvitationDeliveryHandler;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\QueryHandler\FindInvitationDeliveryStatusHandler;
use Fight\AccessControl\Application\AccessControl\Authorization\Admission\RequestAuthority;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthoritativePrincipalResolver;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\CurrentPrincipalProvider;
use Fight\AccessControl\Application\AccessControl\Bootstrap\CommandHandler\BootstrapSuperAdminHandler;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\DeliverPasswordResetHandler;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\ExpirePasswordResetDeliveryHandler;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\RequestPasswordResetHandler;
use Fight\AccessControl\Application\AccessControl\RefreshSession\CommandHandler\RevokeSessionHandler;
use Fight\AccessControl\Application\AccessControl\RefreshSession\QueryHandler\ListActiveSessionsHandler;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionAdministrationAuthorization;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionRevocationService;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\AccessControl\Application\AccessControl\User\Authentication\TokenIssuer;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Application\AccessControl\User\CommandHandler\DisableUserHandler;
use Fight\AccessControl\Application\AccessControl\User\CommandHandler\EnableUserHandler;
use Fight\AccessControl\Application\AccessControl\User\CommandHandler\InvitePendingUserHandler;
use Fight\AccessControl\Application\AccessControl\User\CommandHandler\RestoreUserHandler;
use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
use Fight\AccessControl\Application\AccessControl\User\QueryHandler\GetUserByIdHandler;
use Fight\AccessControl\Application\AccessControl\User\QueryHandler\ListUsersHandler;
use Fight\AccessControl\Application\AccessControl\User\Security\AuthenticationTokenPolicy;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Authorization\AuthenticatedUserPrincipal;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\RequestPasswordReset;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Command\RevokeSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Exception\SessionAdministrationAuthorizationException;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\Command\DisableUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\EnableUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\RestoreUser;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Auth\Security\JwtDecoder;
use Fight\Common\Adapter\Auth\Security\JwtEncoder;
use Fight\Common\Adapter\Auth\Security\PhpPasswordHasher;
use Fight\Common\Adapter\Auth\Security\PhpPasswordValidator;
use Fight\Common\Adapter\Cache\CodeIgniter\CodeIgniterCache;
use Fight\Common\Adapter\EventSourcing\InMemory\InMemoryEventStore;
use Fight\Common\Adapter\FileStorage\FlysystemStorage;
use Fight\Common\Adapter\FileTransfer\Null\NullFileTransport;
use Fight\Common\Adapter\Http\Error\SafeHttpDiagnostics;
use Fight\Common\Adapter\Http\Error\SafeHttpErrorPolicy;
use Fight\Common\Adapter\HttpClient\Guzzle\GuzzleClient;
use Fight\Common\Adapter\HttpClient\Guzzle\GuzzleMessageFactory;
use Fight\Common\Adapter\HttpClient\Guzzle\GuzzleUriFactory;
use Fight\Common\Adapter\HttpClient\Psr18\Psr18Client;
use Fight\Common\Adapter\Messaging\CodeIgniter\QueueCommandBus;
use Fight\Common\Adapter\Messaging\CodeIgniter\QueueEventDispatcher;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\InMemoryCommandRouter;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Adapter\Messaging\Command\Sync\RoutingCommandBus;
use Fight\Common\Adapter\Messaging\Event\Sync\SimpleEventDispatcher;
use Fight\Common\Adapter\Messaging\Handler\CommandMessageHandler;
use Fight\Common\Adapter\Messaging\Handler\EventMessageHandler;
use Fight\Common\Adapter\Messaging\Query\Routing\InMemoryQueryRouter;
use Fight\Common\Adapter\Messaging\Query\RoutingQueryBus;
use Fight\Common\Adapter\Observability\Audit\LoggingAuditLog;
use Fight\Common\Adapter\Observability\Health\HealthReporter;
use Fight\Common\Adapter\Observability\Metrics\NullMetricsCollector;
use Fight\Common\Adapter\Persistence\CodeIgniter\CodeIgniterTransactionalUnitOfWork;
use Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner;
use Fight\Common\Adapter\Routing\CodeIgniter\CodeIgniterUrlGenerator;
use Fight\Common\Adapter\ServiceContainer\CodeIgniter\CacheServices;
use Fight\Common\Adapter\ServiceContainer\CodeIgniter\FilesystemServices;
use Fight\Common\Adapter\ServiceContainer\CodeIgniter\MailServices;
use Fight\Common\Adapter\ServiceContainer\CodeIgniter\MessagingServices;
use Fight\Common\Adapter\ServiceContainer\CodeIgniter\PersistenceServices;
use Fight\Common\Adapter\ServiceContainer\CodeIgniter\RoutingServices;
use Fight\Common\Adapter\ServiceContainer\CodeIgniter\TemplateServices;
use Fight\Common\Adapter\Sms\Null\NullSmsTransport;
use Fight\Common\Adapter\Sms\Twilio\TwilioSmsTransport;
use Fight\Common\Adapter\Socket\MercureHubPublisher;
use Fight\Common\Adapter\Socket\PrivateMercureHubPublisher;
use Fight\Common\Application\Auth\Security\PasswordHasher;
use Fight\Common\Application\Auth\Security\PasswordValidator;
use Fight\Common\Application\FileStorage\FileStorage;
use Fight\Common\Application\Filesystem\Filesystem;
use Fight\Common\Application\FileTransfer\Transport\FileTransport;
use Fight\Common\Application\HttpClient\Message\MessageFactory;
use Fight\Common\Application\HttpClient\Message\UriFactory;
use Fight\Common\Application\HttpClient\Transport\HttpClient;
use Fight\Common\Application\Mail\Message\MailFactory;
use Fight\Common\Application\Mail\Transport\MailTransport;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Event\SynchronousEventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Observability\AuditLog;
use Fight\Common\Application\Observability\HealthAggregator;
use Fight\Common\Application\Observability\MetricsCollector;
use Fight\Common\Application\Process\ProcessRunner;
use Fight\Common\Application\Scheduler\Scheduler;
use Fight\Common\Application\Service\Container;
use Fight\Common\Application\Sms\Transport\SmsTransport;
use Fight\Common\Application\Socket\PrivatePublisher;
use Fight\Common\Application\Socket\Publisher;
use Fight\Common\Application\Templating\TemplateEngine;
use Fight\Common\Domain\EventSourcing\EventMapper;
use Fight\Common\Domain\EventSourcing\EventStore;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Value\DateTime\Timezone;
use GuzzleHttp\Client as GuzzleHttpClient;
use GuzzleHttp\ClientInterface as GuzzleClientInterface;
use League\Flysystem\Filesystem as Flysystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Psr\Http\Client\ClientInterface;
use RuntimeException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Mercure\Hub;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Throwable;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twilio\Rest\Client as TwilioClient;

/**
 * Class Services
 *
 * Composes public package capabilities through native shared factories.
 * Request/response and selected database lifecycles remain framework-owned.
 */
class Services extends BaseService
{
    private const string DUMMY_SALT = 'MlVBUGRVamhLMmpFbElkRQ';
    private const string DUMMY_HASH = 'jjFXmdvA20uS6K/IylXm26Gni6TT/+P+sA9CICbtu/Q';
    private const string DUMMY_PASSWORD_HASH = '$argon2id$v=19$m=65536,t=4,p=1$'.self::DUMMY_SALT.'$'.self::DUMMY_HASH;

    /**
     * Composes the native account read responses
     */
    public static function accountReads(bool $getShared = true): AccountReads
    {
        if ($getShared) {
            return static::getSharedInstance('accountReads');
        }

        $settings = config(AccountTransport::class);

        return new AccountReads($settings->origin, $settings->csrfKey);
    }

    /**
     * Composes the released account and session lifecycle on one native connection
     */
    public static function accountSessions(bool $getShared = true): AccountSessions
    {
        if ($getShared) {
            return static::getSharedInstance('accountSessions');
        }
        $key = config(AccountTransport::class)->accessSigningKey();
        $db = db_connect();
        $users = static::accountUserStore();
        $sessions = new AccountSessionStore($db);
        $clock = new AccountClock();
        $credentials = new AccountRefreshCredentials();
        $policy = new AuthenticationTokenPolicy(
            new DateInterval('PT15M'),
            new DateInterval('P1D'),
            new DateInterval('P2D'),
            new DateInterval('P30D'),
            new DateInterval('P365D'),
            new DateInterval('PT5S')
        );
        $issuer = new TokenIssuer(new JwtEncoder($key), $policy);
        $transactions = static::fightTransactionalUnitOfWork();
        $events = static::fightSynchronousEventDispatcher();

        return new AccountSessions(
            new UserAuthentication(
                $users,
                static::accountActivationStore(),
                $transactions,
                $clock,
                new AccountLoginThrottle(static::throttler()),
                $credentials,
                new PhpPasswordHasher(PASSWORD_ARGON2ID),
                new PhpPasswordValidator(PASSWORD_ARGON2ID),
                $issuer,
                PasswordHash::fromString(self::DUMMY_PASSWORD_HASH),
                $events
            ),
            new SessionLifecycle(
                $users,
                $sessions,
                new SessionRevocationService($sessions),
                $transactions,
                $clock,
                $credentials,
                $issuer,
                $policy,
                $events
            )
        );
    }

    /**
     * Composes the native self-only session transport
     */
    public static function accountOwnedSessions(): AccountOwnedSessions
    {
        $sessions = new AccountSessionStore(db_connect());

        return new AccountOwnedSessions(
            static::accountContexts(),
            new ListActiveSessionsHandler($sessions, new AccountClock(), self::denySessionAdministration()),
            $sessions,
            static::fightSynchronousCommandBus()
        );
    }

    /**
     * Composes the released conditional revocation and post-commit event
     */
    public static function accountRevokeSessionHandler(): RevokeSessionHandler
    {
        return new RevokeSessionHandler(
            new AccountSessionStore(db_connect()),
            new AccountClock(),
            self::denySessionAdministration(),
            static::fightTransactionalUnitOfWork(),
            static::fightSynchronousEventDispatcher()
        );
    }

    /**
     * Composes direct secret-bearing operations using the admitted authority when present
     */
    public static function accountPasswordManagement(?AuthenticatedUserPrincipal $principal = null): PasswordManagement
    {
        $db = db_connect();
        $users = new AccountUserStore($db, $principal);

        return new PasswordManagement(
            $users,
            new AccountPasswordResetStore($db, $users),
            new SessionRevocationService(new AccountSessionStore($db)),
            static::fightTransactionalUnitOfWork(),
            new AccountClock(),
            new PhpPasswordHasher(PASSWORD_ARGON2ID),
            new PhpPasswordValidator(PASSWORD_ARGON2ID),
            PasswordHash::fromString(self::DUMMY_PASSWORD_HASH),
            static::fightSynchronousEventDispatcher()
        );
    }

    /**
     * Composes the explicit private local password-reset capture operation
     */
    public static function accountResetDelivery(): AccountResetDelivery
    {
        $settings = config(AccountTransport::class);
        $secrets = new PasswordResetSecrets($settings->requireLocalResetCaptureKey());
        $db = db_connect();
        $users = new AccountUserStore($db);
        $store = new AccountPasswordResetStore($db, $users);
        $transactions = static::fightTransactionalUnitOfWork();
        $events = static::fightSynchronousEventDispatcher();
        $clock = new AccountClock();
        $mailbox = new PrivateAccountMailbox(rtrim(WRITEPATH, '/').'/account-capture');

        return new AccountResetDelivery(
            $store,
            new DeliverPasswordResetHandler(
                $store,
                $transactions,
                $secrets,
                new PrivatePasswordResetCapture($mailbox, $settings->origin, $store),
                $clock,
                $events,
                $users
            ),
            new ExpirePasswordResetDeliveryHandler($store, $transactions, $events),
            $clock
        );
    }

    /**
     * Composes Users reads and request-bound status changes
     */
    public static function accountUsers(bool $getShared = true): AccountUsers
    {
        if ($getShared) {
            return static::getSharedInstance('accountUsers');
        }
        $users = static::accountUserStore();

        return new AccountUsers(
            static::accountContexts(),
            $users,
            new ListUsersHandler($users),
            new UserDirectoryView(static::accountRoles()),
            self::changeAccountUserStatus(...)
        );
    }

    /**
     * Resolves the default User repository without request-bound authority
     */
    public static function accountUserStore(bool $getShared = true): AccountUserStore
    {
        if ($getShared) {
            return static::getSharedInstance('accountUserStore');
        }

        return new AccountUserStore(db_connect());
    }

    /**
     * Resolves the default activation repository on the shared native connection
     */
    public static function accountActivationStore(bool $getShared = true): AccountActivationStore
    {
        if ($getShared) {
            return static::getSharedInstance('accountActivationStore');
        }

        return new AccountActivationStore(db_connect(), static::accountUserStore());
    }

    /**
     * Resolves the account role catalog through native service composition
     */
    public static function accountRoles(bool $getShared = true): RoleRepository
    {
        if ($getShared) {
            return static::getSharedInstance('accountRoles');
        }

        return new AccountRoles(new AccountPolicy(db_connect()));
    }

    /**
     * Resolves the account permission catalog through native service composition
     */
    public static function accountPermissions(bool $getShared = true): PermissionRepository
    {
        if ($getShared) {
            return static::getSharedInstance('accountPermissions');
        }

        return new AccountPermissions(new AccountPolicy(db_connect()));
    }

    /**
     * Creates the native route-bound permission gate for current-account routes
     */
    public static function accountPermission(bool $getShared = true): PermissionFilter
    {
        if ($getShared) {
            return static::getSharedInstance('accountPermission');
        }
        $authentication = new RequestAuthentication(static function (IncomingRequest $request): ?RequestAuthority {
            $header = BrowserTransport::header($request, 'Authorization');
            if ($header === '') {
                return null;
            }
            $decoder = new JwtDecoder(config(AccountTransport::class)->accessSigningKey());

            return RequestAuthority::user(new CurrentPrincipalProvider(
                new AccountBearer($decoder, $header ?? ''),
                self::accountPrincipalResolver()
            ));
        }, static::accountContexts());
        $diagnostics = new class implements SafeHttpDiagnostics {
            /**
             * Reports a fixed diagnostic without request or exception details
             */
            public function report(Throwable $failure): void
            {
                if ((new SafeHttpErrorPolicy())->status($failure) >= 500) {
                    log_message('error', 'Account permission admission failed.');
                }
            }
        };

        return new PermissionFilter(
            static fn (): Router => static::router(),
            $authentication,
            new SafeErrorResponder(config(App::class), $diagnostics, new AccountErrorProjection())
        );
    }

    /**
     * Creates the native HTTP permission adapter for the password filter to reuse
     */
    public static function accountPermissionFilter(): AccountPermission
    {
        return new AccountPermission();
    }

    /**
     * Creates request-keyed storage for admitted password input
     */
    public static function passwordInputs(bool $getShared = true): PasswordInputs
    {
        if ($getShared) {
            return static::getSharedInstance('passwordInputs');
        }

        return new PasswordInputs();
    }

    /**
     * Creates request-keyed storage for the released admitted context
     */
    public static function accountContexts(bool $getShared = true): RequestContexts
    {
        if ($getShared) {
            return static::getSharedInstance('accountContexts');
        }

        return new RequestContexts();
    }

    /**
     * Creates the safe current-principal projection
     */
    public static function accountPrincipal(): AccountPrincipal
    {
        return new AccountPrincipal(static::accountContexts(), static::accountUserStore());
    }

    /**
     * Resolves the permanent bootstrap evidence repository on the shared native connection
     */
    public static function accountBootstrapEvidence(bool $getShared = true): AccountBootstrapEvidence
    {
        if ($getShared) {
            return static::getSharedInstance('accountBootstrapEvidence');
        }

        return new AccountBootstrapEvidence(db_connect());
    }

    /**
     * Verifies the local bootstrap target against the checkout configuration, not the connected driver
     */
    public static function verifiedAccountBootstrapEvidence(): AccountBootstrapEvidence
    {
        self::requireLocalBootstrap();
        $database = config(Database::class)->default['database'] ?? null;
        if (!is_string($database) || $database === '') {
            throw new RuntimeException('The local account database name is not configured.');
        }
        $evidence = static::accountBootstrapEvidence();
        $evidence->assertTarget($database);

        return $evidence;
    }

    /**
     * Resolves the package's fixed System identity for local attribution
     */
    public static function accountBootstrapActor(): SystemId
    {
        return SystemId::generate();
    }

    /**
     * Composes the bootstrap-only command router outside the queued and HTTP services
     */
    public static function accountBootstrapBus(): SynchronousCommandBus
    {
        self::requireLocalBootstrap();
        $secrets = new InvitationSecrets(config(AccountTransport::class)->activationEncryptionKey());
        $router = new InMemoryCommandRouter();
        $router->registerHandler(BootstrapSuperAdminHandler::commandRegistration(), new BootstrapSuperAdminHandler(
            self::accountManagedPolicy(),
            static::accountBootstrapEvidence(),
            static::accountUserStore(),
            static::accountRoles(),
            static::accountPermissions(),
            static::accountActivationStore(),
            static::fightTransactionalUnitOfWork(),
            $secrets,
            $secrets,
            new AccountClock()
        ));

        return new RoutingCommandBus($router);
    }

    /**
     * Composes the current-state reads for local invitation inspection
     */
    public static function accountBootstrapQueries(): QueryBus
    {
        self::requireLocalBootstrap();
        $router = new InMemoryQueryRouter();
        $router->registerHandler(GetUserByIdHandler::queryRegistration(), new GetUserByIdHandler(
            static::accountUserStore()
        ));
        $router->registerHandler(
            FindInvitationDeliveryStatusHandler::queryRegistration(),
            new FindInvitationDeliveryStatusHandler(static::accountActivationStore())
        );

        return new RoutingQueryBus($router);
    }

    /**
     * Composes the local recovery handlers and scopes the capture provider to one admitted generation
     */
    public static function accountBootstrapInvitationBus(?ActivationDeliveryId $capture): SynchronousCommandBus
    {
        self::requireLocalBootstrap();
        $grants = static::accountActivationStore();
        if ($capture !== null) {
            $grant = $grants->getByDeliveryId($capture);
            if ($grant === null || !$grant->isBootstrap()) {
                throw new RuntimeException('The exact bootstrap grant is unavailable.');
            }

            return self::localInvitationCaptureBus($grant);
        }
        $secrets = new InvitationSecrets(config(AccountTransport::class)->activationEncryptionKey());
        $transactions = static::fightTransactionalUnitOfWork();
        $clock = new AccountClock();
        $events = static::fightSynchronousEventDispatcher();
        $router = new InMemoryCommandRouter();
        $router->registerHandler(
            RetryInvitationDeliveryHandler::commandRegistration(),
            new RetryInvitationDeliveryHandler($grants, $transactions, $clock, $events)
        );
        $router->registerHandler(
            ResendInvitationDeliveryHandler::commandRegistration(),
            new ResendInvitationDeliveryHandler($grants, $transactions, $secrets, $secrets, $clock, $events)
        );

        return new RoutingCommandBus($router);
    }

    /**
     * Composes the private capture provider for one exact admitted local delivery
     */
    public static function localInvitationCaptureBus(ActivationGrant $grant): SynchronousCommandBus
    {
        self::requireLocalBootstrap();
        $settings = config(AccountTransport::class);
        $router = new InMemoryCommandRouter();
        $router->registerHandler(DeliverUserInvitationHandler::commandRegistration(), new DeliverUserInvitationHandler(
            static::accountActivationStore(),
            static::fightTransactionalUnitOfWork(),
            new InvitationSecrets($settings->activationEncryptionKey()),
            new PrivateInvitationCapture(rtrim(WRITEPATH, '/').'/account-capture', $settings->origin, $grant),
            new AccountClock(),
            static::fightSynchronousEventDispatcher()
        ));

        return new RoutingCommandBus($router);
    }

    /**
     * Creates the presentation greeting
     */
    public static function starterGreeting(bool $getShared = true): StarterGreeting
    {
        if ($getShared) {
            return static::getSharedInstance('starterGreeting');
        }

        return new StarterGreeting();
    }

    /**
     * Creates the queued command pipeline
     */
    public static function fightCommandBus(bool $getShared = true): QueueCommandBus
    {
        if ($getShared) {
            return static::getSharedInstance('fightCommandBus');
        }

        return MessagingServices::queueCommandBus(service('queue'), 'fight', 'fight-command');
    }

    /**
     * Creates the queued event pipeline
     */
    public static function fightEventDispatcher(bool $getShared = true): QueueEventDispatcher
    {
        if ($getShared) {
            return static::getSharedInstance('fightEventDispatcher');
        }

        return MessagingServices::queueEventDispatcher(service('queue'), 'fight', 'fight-event');
    }

    /**
     * Creates the queue command delivery handler with the synchronous pipeline
     */
    public static function fightCommandMessageHandler(bool $getShared = true): CommandMessageHandler
    {
        if ($getShared) {
            return static::getSharedInstance('fightCommandMessageHandler');
        }

        return MessagingServices::commandMessageHandler(static::fightSynchronousCommandBus());
    }

    /**
     * Creates the queue event delivery handler with the synchronous pipeline
     */
    public static function fightEventMessageHandler(bool $getShared = true): EventMessageHandler
    {
        if ($getShared) {
            return static::getSharedInstance('fightEventMessageHandler');
        }

        return MessagingServices::eventMessageHandler(static::fightSynchronousEventDispatcher());
    }

    /**
     * Resolves native validation
     */
    public static function fightValidation(bool $getShared = true): ValidationInterface
    {
        if ($getShared) {
            return static::getSharedInstance('fightValidation');
        }

        return service('validation');
    }

    /**
     * Resolves the native request lifecycle
     */
    public static function fightRequest(bool $getShared = true): RequestInterface
    {
        if ($getShared) {
            return static::getSharedInstance('fightRequest');
        }

        return service('request');
    }

    /**
     * Resolves the native response lifecycle
     */
    public static function fightResponse(bool $getShared = true): ResponseInterface
    {
        if ($getShared) {
            return static::getSharedInstance('fightResponse');
        }

        return service('response');
    }

    /**
     * Creates the adapter over the selected shared native connection
     */
    public static function fightTransactionalUnitOfWork(bool $getShared = true): CodeIgniterTransactionalUnitOfWork
    {
        if ($getShared) {
            return static::getSharedInstance('fightTransactionalUnitOfWork');
        }

        return PersistenceServices::codeIgniterTransactionalUnitOfWork(db_connect());
    }

    /**
     * Creates the native cache adapter
     */
    public static function fightCache(bool $getShared = true): CodeIgniterCache
    {
        if ($getShared) {
            return static::getSharedInstance('fightCache');
        }

        return CacheServices::cache(cache());
    }

    /**
     * Creates the native named-route generator
     */
    public static function fightUrlGenerator(bool $getShared = true): CodeIgniterUrlGenerator
    {
        if ($getShared) {
            return static::getSharedInstance('fightUrlGenerator');
        }

        return RoutingServices::urlGenerator(service('routes'), config('App')->baseURL);
    }

    /**
     * Creates public mail messages
     */
    public static function fightMailFactory(bool $getShared = true): MailFactory
    {
        if ($getShared) {
            return static::getSharedInstance('fightMailFactory');
        }

        return MailServices::mailFactory();
    }

    /**
     * Creates a safe local mailer
     */
    public static function fightMailer(bool $getShared = true): MailerInterface
    {
        if ($getShared) {
            return static::getSharedInstance('fightMailer');
        }

        return new Mailer(new NullTransport());
    }

    /**
     * Creates the mail adapter over the registered mailer
     */
    public static function fightMailTransport(bool $getShared = true): MailTransport
    {
        if ($getShared) {
            return static::getSharedInstance('fightMailTransport');
        }

        return MailServices::mailTransport(static::fightMailer());
    }

    /**
     * Creates the template adapter over the registered Twig environment
     */
    public static function fightTemplateEngine(bool $getShared = true): TemplateEngine
    {
        if ($getShared) {
            return static::getSharedInstance('fightTemplateEngine');
        }

        return TemplateServices::templateEngine(static::fightTwigEnvironment());
    }

    /**
     * Creates the filesystem capability
     */
    public static function fightFilesystem(bool $getShared = true): Filesystem
    {
        if ($getShared) {
            return static::getSharedInstance('fightFilesystem');
        }

        return FilesystemServices::filesystem();
    }

    /**
     * Creates the public password hashing capability
     */
    public static function fightPasswordHasher(bool $getShared = true): PasswordHasher
    {
        if ($getShared) {
            return static::getSharedInstance('fightPasswordHasher');
        }

        return new PhpPasswordHasher(PASSWORD_DEFAULT);
    }

    /**
     * Creates the public password validation capability
     */
    public static function fightPasswordValidator(bool $getShared = true): PasswordValidator
    {
        if ($getShared) {
            return static::getSharedInstance('fightPasswordValidator');
        }

        return new PhpPasswordValidator(PASSWORD_DEFAULT);
    }

    /**
     * Creates a JWT encoder with environment-qualified credentials
     */
    public static function fightJwtEncoder(bool $getShared = true): JwtEncoder
    {
        if ($getShared) {
            return static::getSharedInstance('fightJwtEncoder');
        }

        return new JwtEncoder(config('FightCommon')->jwtSecretForEnvironment());
    }

    /**
     * Creates a JWT decoder with environment-qualified credentials
     */
    public static function fightJwtDecoder(bool $getShared = true): JwtDecoder
    {
        if ($getShared) {
            return static::getSharedInstance('fightJwtDecoder');
        }

        return new JwtDecoder(config('FightCommon')->jwtSecretForEnvironment());
    }

    /**
     * Creates the intentionally unconfigured event mapper
     */
    public static function fightEventMapper(bool $getShared = true): EventMapper
    {
        if ($getShared) {
            return static::getSharedInstance('fightEventMapper');
        }

        return new EventMapper([]);
    }

    /**
     * Creates the in-memory event store over the registered mapper
     */
    public static function fightEventStore(bool $getShared = true): EventStore
    {
        if ($getShared) {
            return static::getSharedInstance('fightEventStore');
        }

        return new InMemoryEventStore(static::fightEventMapper());
    }

    /**
     * Creates the synchronous command pipeline over the registered router
     */
    public static function fightSynchronousCommandBus(bool $getShared = true): SynchronousCommandBus
    {
        if ($getShared) {
            return static::getSharedInstance('fightSynchronousCommandBus');
        }

        return new RoutingCommandBus(static::fightCommandRouter());
    }

    /**
     * Creates the synchronous event pipeline
     */
    public static function fightSynchronousEventDispatcher(bool $getShared = true): SynchronousEventDispatcher
    {
        if ($getShared) {
            return static::getSharedInstance('fightSynchronousEventDispatcher');
        }

        return new SimpleEventDispatcher();
    }

    /**
     * Creates the HTTP adapter over the registered provider client
     */
    public static function fightHttpClient(bool $getShared = true): HttpClient
    {
        if ($getShared) {
            return static::getSharedInstance('fightHttpClient');
        }

        return new GuzzleClient(static::fightGuzzleClient());
    }

    /**
     * Creates the PSR-18 adapter over the registered HTTP capability
     */
    public static function fightPsr18Client(bool $getShared = true): ClientInterface
    {
        if ($getShared) {
            return static::getSharedInstance('fightPsr18Client');
        }

        return new Psr18Client(service('fightHttpClient'));
    }

    /**
     * Creates HTTP messages
     */
    public static function fightMessageFactory(bool $getShared = true): MessageFactory
    {
        if ($getShared) {
            return static::getSharedInstance('fightMessageFactory');
        }

        return new GuzzleMessageFactory();
    }

    /**
     * Creates HTTP URIs
     */
    public static function fightUriFactory(bool $getShared = true): UriFactory
    {
        if ($getShared) {
            return static::getSharedInstance('fightUriFactory');
        }

        return new GuzzleUriFactory();
    }

    /**
     * Creates file storage over the registered local filesystem
     */
    public static function fightFileStorage(bool $getShared = true): FileStorage
    {
        if ($getShared) {
            return static::getSharedInstance('fightFileStorage');
        }

        return new FlysystemStorage(static::fightFlysystem());
    }

    /**
     * Creates the safe null file-transfer capability
     */
    public static function fightFileTransfer(bool $getShared = true): FileTransport
    {
        if ($getShared) {
            return static::getSharedInstance('fightFileTransfer');
        }

        return new NullFileTransport();
    }

    /**
     * Creates process execution with the native logger
     */
    public static function fightProcessRunner(bool $getShared = true): ProcessRunner
    {
        if ($getShared) {
            return static::getSharedInstance('fightProcessRunner');
        }

        return new SymfonyProcessRunner(service('logger'));
    }

    /**
     * Creates scheduling over the registered process runner
     */
    public static function fightScheduler(bool $getShared = true): Scheduler
    {
        if ($getShared) {
            return static::getSharedInstance('fightScheduler');
        }

        return Scheduler::withProcessRunner(
            new Timezone(config('FightCommon')->timezone),
            WRITEPATH,
            static::fightProcessRunner(),
            service('logger')
        );
    }

    /**
     * Creates audit recording with the native logger
     */
    public static function fightAuditLog(bool $getShared = true): AuditLog
    {
        if ($getShared) {
            return static::getSharedInstance('fightAuditLog');
        }

        return new LoggingAuditLog(service('logger'));
    }

    /**
     * Creates the safe null metrics capability
     */
    public static function fightMetrics(bool $getShared = true): MetricsCollector
    {
        if ($getShared) {
            return static::getSharedInstance('fightMetrics');
        }

        return new NullMetricsCollector();
    }

    /**
     * Creates the health aggregator
     */
    public static function fightHealthReporter(bool $getShared = true): HealthAggregator
    {
        if ($getShared) {
            return static::getSharedInstance('fightHealthReporter');
        }

        return new HealthReporter();
    }

    /**
     * Creates the production SMS adapter or safe local null transport
     */
    public static function fightSmsTransport(bool $getShared = true): SmsTransport
    {
        if ($getShared) {
            return static::getSharedInstance('fightSmsTransport');
        }

        if (ENVIRONMENT === 'production') {
            return new TwilioSmsTransport(static::fightTwilioClient());
        }

        return new NullSmsTransport();
    }

    /**
     * Creates the credential-qualified SMS provider client
     */
    public static function fightTwilioClient(bool $getShared = true): TwilioClient
    {
        if ($getShared) {
            return static::getSharedInstance('fightTwilioClient');
        }
        $config = config('FightCommon');

        return new TwilioClient(
            $config->twilioAccountSidForEnvironment(),
            $config->twilioAuthTokenForEnvironment()
        );
    }

    /**
     * Creates the production hub or safe local mock hub
     */
    public static function fightMercureHub(bool $getShared = true): HubInterface
    {
        if ($getShared) {
            return static::getSharedInstance('fightMercureHub');
        }
        $config = config('FightCommon');
        $url = $config->mercureUrlForEnvironment();
        $tokenProvider = new StaticTokenProvider($config->mercureJwtForEnvironment());

        if (ENVIRONMENT === 'production') {
            return new Hub($url, $tokenProvider);
        }

        return new MockHub(
            $url,
            $tokenProvider,
            static fn (): string => 'local-profile'
        );
    }

    /**
     * Creates public publication over the registered hub
     */
    public static function fightPublisher(bool $getShared = true): Publisher
    {
        if ($getShared) {
            return static::getSharedInstance('fightPublisher');
        }

        return new MercureHubPublisher(service('fightMercureHub'));
    }

    /**
     * Creates private publication over the registered hub
     */
    public static function fightPrivatePublisher(bool $getShared = true): PrivatePublisher
    {
        if ($getShared) {
            return static::getSharedInstance('fightPrivatePublisher');
        }

        return new PrivateMercureHubPublisher(service('fightMercureHub'));
    }

    /**
     * Creates the project-wide Fight service container backed by native factories
     */
    public static function fightServiceContainer(bool $getShared = true): Container
    {
        if ($getShared) {
            return static::getSharedInstance('fightServiceContainer');
        }

        $container = new Container();
        $container->factory(
            InvitePendingUserHandler::class,
            static fn (): InvitePendingUserHandler => self::accountInvitePendingUserHandler()
        );
        $container->factory(
            RequestPasswordResetHandler::class,
            static fn(): RequestPasswordResetHandler => static::accountRequestPasswordResetHandler()
        );

        $container->factory(
            RevokeSessionHandler::class,
            static fn(): RevokeSessionHandler => static::accountRevokeSessionHandler()
        );

        return $container;
    }

    /**
     * Creates the shared command router for project handler registrations
     */
    public static function fightCommandRouter(bool $getShared = true): ServiceAwareCommandRouter
    {
        if ($getShared) {
            return static::getSharedInstance('fightCommandRouter');
        }

        $router = new ServiceAwareCommandRouter(static::fightServiceContainer());
        $router->registerHandler(InvitePendingUserHandler::commandRegistration(), InvitePendingUserHandler::class);
        $router->registerHandler(RevokeSession::class, RevokeSessionHandler::class);
        if (config(AccountTransport::class)->canStageLocalPasswordResets()) {
            $router->registerHandler(RequestPasswordReset::class, RequestPasswordResetHandler::class);
        }

        return $router;
    }

    /**
     * Creates the released reset-request handler on the selected native connection
     */
    public static function accountRequestPasswordResetHandler(bool $getShared = true): RequestPasswordResetHandler
    {
        if ($getShared) {
            return static::getSharedInstance('accountRequestPasswordResetHandler');
        }

        $secrets = new PasswordResetSecrets(config(AccountTransport::class)->requireLocalResetCaptureKey());
        $db = db_connect();
        $users = new AccountUserStore($db);

        return new RequestPasswordResetHandler(
            $users,
            new AccountPasswordResetStore($db, $users),
            static::fightTransactionalUnitOfWork(),
            $secrets,
            $secrets,
            new AccountClock(),
            static::fightSynchronousEventDispatcher()
        );
    }

    /**
     * Creates the shared HTTP provider client
     */
    public static function fightGuzzleClient(bool $getShared = true): GuzzleClientInterface
    {
        if ($getShared) {
            return static::getSharedInstance('fightGuzzleClient');
        }

        return new GuzzleHttpClient();
    }

    /**
     * Creates the shared template environment
     */
    public static function fightTwigEnvironment(bool $getShared = true): Environment
    {
        if ($getShared) {
            return static::getSharedInstance('fightTwigEnvironment');
        }

        return new Environment(new ArrayLoader(['receipt.twig' => 'Fight {{ framework }} receipt']));
    }

    /**
     * Creates the shared local storage provider
     */
    public static function fightFlysystem(bool $getShared = true): FilesystemOperator
    {
        if ($getShared) {
            return static::getSharedInstance('fightFlysystem');
        }

        return new Flysystem(
            new LocalFilesystemAdapter(config('FightCommon')->storagePath)
        );
    }

    /**
     * Defines the installation's fixed managed policy for bootstrap and invitation issuance
     */
    private static function accountManagedPolicy(): ManagedPolicy
    {
        $permissions = [];
        foreach (AccountPermissions::MANAGED as $id => $name) {
            $permissions[] = ['id' => $id, 'name' => $name, 'tier' => PermissionTier::ADMIN_SAFE->value];
        }

        return ManagedPolicy::fromArray([
            'permissions'               => $permissions,
            'roles'                     => [
                [
                    'id'             => AccountPolicy::ROLE_ID,
                    'name'           => Role::SUPER_ADMIN_NAME,
                    'permission_ids' => array_keys(AccountPermissions::MANAGED)
                ],
                [
                    'id'             => AccountPolicy::MEMBER_ROLE_ID,
                    'name'           => AccountPolicy::MEMBER_ROLE_NAME,
                    'permission_ids' => []
                ]
            ],
            'referenced_permission_ids' => []
        ]);
    }

    /**
     * Composes ordinary invitation writes on the same native connection
     */
    private static function accountInvitePendingUserHandler(): InvitePendingUserHandler
    {
        $secrets = new InvitationSecrets(config(AccountTransport::class)->activationEncryptionKey());

        return new InvitePendingUserHandler(
            static::accountUserStore(),
            static::accountActivationStore(),
            static::fightTransactionalUnitOfWork(),
            $secrets,
            $secrets,
            new AccountClock(),
            static::fightSynchronousEventDispatcher(),
            new AccountLifecycleAudit(db_connect()),
            self::accountManagedPolicy(),
            static::accountRoles()
        );
    }

    /**
     * Verifies bootstrap composition runs only in the selected local Spark environment
     */
    private static function requireLocalBootstrap(): void
    {
        if (
            PHP_SAPI !== 'cli' || ENVIRONMENT !== 'development'
            || BrowserOrigin::authority(config(AccountTransport::class)->origin) === null
        ) {
            throw new RuntimeException('The local account environment is unavailable.');
        }
    }

    /**
     * Runs the released handler with the admitted actor and one native transaction
     */
    private static function changeAccountUserStatus(
        AuthenticatedUserPrincipal $actor,
        DisableUser|EnableUser|RestoreUser $command
    ): void {
        $db = db_connect();
        $clock = new AccountClock();
        $sessions = new AccountSessionStore($db);
        $permission = PermissionName::fromString(match (true) {
            $command instanceof DisableUser => AccountPermissions::DISABLE_USERS,
            $command instanceof EnableUser => AccountPermissions::ENABLE_USERS,
            default => AccountPermissions::RESTORE_USERS
        });
        $fence = new AccountUserLifecycleFence($db, self::accountPrincipalResolver(), $actor, $permission);
        $users = new AccountUserStore($db, lifecycleFence: $fence);
        $audit = new AccountLifecycleAudit($db);
        $transactions = static::fightTransactionalUnitOfWork();
        $events = static::fightSynchronousEventDispatcher();
        if ($command instanceof RestoreUser) {
            $secrets = new InvitationSecrets(config(AccountTransport::class)->activationEncryptionKey());
            $handler = new RestoreUserHandler(
                $users,
                static::accountActivationStore(),
                $secrets,
                $secrets,
                $clock,
                $transactions,
                $events,
                $audit
            );
        } elseif ($command instanceof DisableUser) {
            $handler = new DisableUserHandler(
                $users,
                new SessionRevocationService($sessions),
                $clock,
                $transactions,
                $events,
                new AccountPasswordResetStore($db, $users),
                $audit
            );
        } else {
            $handler = new EnableUserHandler($users, $transactions, $events, $clock, $audit);
        }
        $handler->handle(CommandMessage::create($command));
    }

    /**
     * Resolves live principal authority from the same native connection used for account writes
     */
    private static function accountPrincipalResolver(): AuthoritativePrincipalResolver
    {
        $db = db_connect();

        return new AuthoritativePrincipalResolver(
            static::accountUserStore(),
            new AccountSessionStore($db),
            static::accountRoles(),
            static::accountPermissions(),
            new AccountClock()
        );
    }

    /**
     * Disables other-user session administration in both released handlers
     */
    private static function denySessionAdministration(): SessionAdministrationAuthorization
    {
        return new class implements SessionAdministrationAuthorization {
            /**
             * Rejects all cross-account operations
             */
            public function assertCanManageSessions(UserId $actorId, UserId $userId): void
            {
                throw new SessionAdministrationAuthorizationException('Session administration is not configured.');
            }
        };
    }
}
