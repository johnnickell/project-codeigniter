<?php

declare(strict_types=1);

use CodeIgniter\Boot;
use CodeIgniter\Config\Services as CoreServices;
use CodeIgniter\HTTP\SiteURI;
use Config\App;
use Config\Paths;
use Fight\Common\Application\Observability\HealthCheck;
use Fight\Common\Application\Observability\MetricsCollector;
use Fight\Common\Application\Process\ProcessBuilder;
use Fight\Common\Application\Sms\Message\SmsMessage;
use Fight\Common\Domain\EventSourcing\Exception\EventMappingException;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Exception\LookupException;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Messaging\Event\Event;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Observability\AuditEntry;
use Fight\Common\Domain\Observability\HealthResult;
use Fight\Common\Domain\Observability\HealthStatus;
use Symfony\Component\Mercure\Hub;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

$projectRoot = dirname(__DIR__);
chdir($projectRoot);

defined('FCPATH') || define('FCPATH', $projectRoot.'/public/');
defined('ENVIRONMENT') || define('ENVIRONMENT', 'production');

require $projectRoot.'/app/Config/Paths.php';

$paths = new Paths();
require $paths->systemDirectory.'/Boot.php';
Boot::bootConsole($paths);

try {
    // Check the committed default before BaseConfig can apply environment overrides.
    $defaultApp = (new ReflectionClass(App::class))->newInstanceWithoutConstructor();
    productionAssert(
        'http://localhost:18085/' === (new SiteURI($defaultApp))->getBaseURL(),
        'The committed HTTP base URL must resolve to http://localhost:18085/.'
    );

    // Exercise application-owned credential guards directly, not this script's exit/output contract.
    $config = config('FightCommon');
    foreach (['jwtSecret', 'mercureUrl', 'mercureJwt', 'twilioAccountSid', 'twilioAuthToken'] as $property) {
        $configured = $config->{$property};
        $config->{$property} = '';
        $rejected = false;
        try {
            $config->{$property.'ForEnvironment'}();
        } catch (RuntimeException $exception) {
            $rejected = $exception->getMessage() === "FightCommon production configuration requires {$property}.";
        } finally {
            $config->{$property} = $configured;
        }
        productionAssert($rejected, "Production configuration accepted missing {$property}.");
    }

    $jwtEncoder = service('fightJwtEncoder');
    $jwtDecoder = service('fightJwtDecoder');
    $configuredHub = service('fightMercureHub');
    productionAssert($configuredHub instanceof Hub, 'Production profile must construct a configured Mercure Hub.');

    $token = $jwtEncoder->encode(['sub' => 'production-profile'], new DateTimeImmutable('2030-01-01T00:00:00+00:00'));
    productionAssert('production-profile' === $jwtDecoder->decode($token)['sub'], 'JWT round trip failed.');

    $validation = service('fightValidation');
    $validation->setRules(['profile' => 'required']);
    productionAssert($validation->run(['profile' => 'verified']), 'Validation service failed.');
    productionAssert('CLI' === service('fightRequest')->getMethod(), 'Request service did not boot as a CLI request.');
    productionAssert(
        '/' === service('fightRequest')->getUri()->getPath(),
        'Request service did not provide the root URI.'
    );

    $cacheKey = 'production-profile-'.bin2hex(random_bytes(4));
    productionAssert(
        'cached' === service('fightCache')->read($cacheKey, static fn (): string => 'cached', 60),
        'Cache service failed.'
    );
    $renderedProfile = service('fightTemplateEngine')->render('receipt.twig', ['framework' => 'production']);
    productionAssert('Fight production receipt' === $renderedProfile, 'Template service failed.');
    $mail = service('fightMailFactory')->createMessage()
        ->setSubject('Production profile')
        ->addFrom('profile@example.test')
        ->addTo('profile@example.test')
        ->addContent('safe local mail transport', 'text/plain');
    service('fightMailTransport')->send($mail);

    $filesystemPath = WRITEPATH.'production-profile-'.bin2hex(random_bytes(4));
    try {
        service('fightFilesystem')->mkdir($filesystemPath);
        service('fightFilesystem')->put($filesystemPath.'/receipt.txt', 'verified');
        productionAssert(
            'verified' === service('fightFilesystem')->get($filesystemPath.'/receipt.txt'),
            'Filesystem service failed.'
        );

        $storage = service('fightFileStorage');
        $storageKey = 'production-profile/'.bin2hex(random_bytes(4)).'.txt';
        $storage->putFile($storageKey, 'stored');
        productionAssert('stored' === $storage->getFileContents($storageKey), 'File storage service failed.');
        $storage->removeFile($storageKey);
    } finally {
        service('fightFilesystem')->remove($filesystemPath);
    }

    service('fightFileTransfer')->sendFile('/production-profile.txt', 'safe fallback');
    productionAssert(
        '' === service('fightFileTransfer')->retrieveFileContents('/production-profile.txt'),
        'File transfer fallback was not safe.'
    );

    $responses = new GuzzleHttp\Handler\MockHandler([
        new GuzzleHttp\Psr7\Response(202, [], 'http'),
        new GuzzleHttp\Psr7\Response(203, [], 'psr18')
    ]);
    CoreServices::injectMock(
        'fightHttpClient',
        new Fight\Common\Adapter\HttpClient\Guzzle\GuzzleClient(new GuzzleHttp\Client(['handler' => $responses]))
    );
    $request = service('fightMessageFactory')->createRequest(
        'GET',
        service('fightUriFactory')->createUri('https://profile.test/receipt')
    );
    productionAssert(
        202 === service('fightHttpClient')->send($request)->getStatusCode(),
        'HTTP client service failed.'
    );
    productionAssert(
        203 === service('fightPsr18Client', false)->sendRequest($request)->getStatusCode(),
        'PSR-18 client service failed.'
    );

    $processOutput = '';
    $process = ProcessBuilder::create([PHP_BINARY, '-r', 'echo "production-process";'])
        ->stdout(static function (string $chunk) use (&$processOutput): void {
            $processOutput .= $chunk;
        })
        ->getProcess();
    service('fightProcessRunner')->attach($process);
    service('fightProcessRunner')->run();
    productionAssert('production-process' === $processOutput, 'Process runner failed.');

    $scheduled = false;
    $scheduler = service('fightScheduler');
    $scheduledJob = 'production-profile-'.bin2hex(random_bytes(4));
    $scheduledLock = WRITEPATH.$scheduledJob.'.lock';
    @unlink($scheduledLock);
    try {
        $scheduler->addJob($scheduledJob, static fn (): bool => true, static function () use (&$scheduled): void {
            $scheduled = true;
        });
        $scheduler->run();
        productionAssert($scheduled, 'Scheduler did not execute its due job.');
    } finally {
        @unlink($scheduledLock);
    }

    service('fightAuditLog')->record(AuditEntry::record('production-profile', 'verified'));
    $metrics = new class implements MetricsCollector {
        /** @var list<array{string, array<string, string>}> */
        public array $increments = [];
        public function increment(string $metric, array $tags = []): void
        {
            $this->increments[] = [$metric, $tags];
        }
        public function gauge(string $metric, float $value, array $tags = []): void
        {
        }
        public function histogram(string $metric, float $value, array $tags = []): void
        {
        }
    };
    CoreServices::injectMock('fightMetrics', $metrics);
    service('fightMetrics')->increment('profile.completed', ['environment' => 'production']);
    productionAssert(
        [['profile.completed', ['environment' => 'production']]] === $metrics->increments,
        'Metrics service did not record the measurement.'
    );

    $health = service('fightHealthReporter');
    $health->addCheck(new class implements HealthCheck {
        public function name(): string
        {
            return 'production-profile';
        }
        public function check(): HealthResult
        {
            return new HealthResult('production-profile', HealthStatus::healthy(), 'available');
        }
    });
    productionAssert($health->report()->isHealthy(), 'Health reporter failed.');

    $twilioRequests = [];
    $twilioHttpClient = new class ($twilioRequests) implements \Twilio\Http\Client {
        public bool $fail = false;
        /** @var list<array{method: string, data: array<string, mixed>}> */
        // Assertions observe the referenced collection outside this double.
        private array $requests; // @phpstan-ignore property.onlyWritten

        /** @param list<array{method: string, data: array<string, mixed>}> $requests */
        public function __construct(array &$requests)
        {
            $this->requests =& $requests;
        }

        /**
         * @phpstan-param array<string, mixed> $params
         * @phpstan-param array<string, mixed> $data
         * @phpstan-param array<string, mixed> $headers
         * @phpstan-param mixed $authStrategy
         */
        public function request(
            string $method,
            string $url,
            array $params = [],
            array $data = [],
            array $headers = [],
            ?string $user = null,
            ?string $password = null,
            ?int $timeout = null,
            $authStrategy = null
        ): \Twilio\Http\Response {
            $this->requests[] = ['method' => $method, 'data' => $data];
            if ($this->fail) {
                return new \Twilio\Http\Response(503, '{"code":20500,"message":"test provider unavailable"}');
            }

            return new \Twilio\Http\Response(201, '{"sid":"SM00000000000000000000000000000000"}');
        }
    };
    $config = config('FightCommon');
    CoreServices::injectMock('fightTwilioClient', new \Twilio\Rest\Client(
        $config->twilioAccountSidForEnvironment(),
        $config->twilioAuthTokenForEnvironment(),
        null,
        null,
        $twilioHttpClient
    ));
    $sms = service('fightSmsTransport');
    productionAssert(
        $sms instanceof \Fight\Common\Adapter\Sms\Twilio\TwilioSmsTransport,
        'Production profile did not select the Twilio SMS transport.'
    );
    $sms->send(SmsMessage::create('+15550000001', '+15550000002')->setBody('production profile'));
    productionAssert(
        [[
        'method' => 'POST',
        'data'   => [
            'To'   => '+15550000001',
            'From' => '+15550000002',
            'Body' => 'production profile'
        ]
        ]] === $twilioRequests,
        'Twilio SMS transport did not send the expected to, from, and body through the injected HTTP client.'
    );

    $twilioHttpClient->fail = true;
    $smsFailure = null;
    try {
        $sms->send(SmsMessage::create('+15550000001', '+15550000002')->setBody('intercepted failure'));
    } catch (\Fight\Common\Application\Sms\Exception\SmsException $failure) {
        $smsFailure = $failure;
    }
    productionAssert(
        $smsFailure?->getPrevious() instanceof \Twilio\Exceptions\RestException,
        'SMS provider failure lost its cause or was swallowed.'
    );
    productionAssert(count($twilioRequests) === 2, 'SMS failure did not use the intercepted transport.');

    try {
        service('fightEventStore')->append(
            new StreamId('profile', 'default'),
            0,
            [EventMessage::create(new class ('mapping-required') implements Event {
                public function __construct(public readonly string $value)
                {
                }
                public static function fromArray(array $data): static
                {
                    return new self($data['value']);
                }
                public function toArray(): array
                {
                    return ['value' => $this->value];
                }
            })]
        );
        throw new RuntimeException('Event store accepted an unmapped application event.');
    } catch (EventMappingException) {
        productionAssert(
            [] === [...service('fightEventStore')->readAllAfter(0, 1)],
            'Event store wrote an unmapped event.'
        );
    }
    try {
        service('fightSynchronousCommandBus')->execute(new class implements Command {
            public static function fromArray(array $data): static
            {
                return new self();
            }
            public function toArray(): array
            {
                return [];
            }
        });
        throw new RuntimeException('Synchronous command bus accepted an unhandled command.');
    } catch (LookupException) {
        // Application command handlers remain project-owned and must be registered explicitly.
    }
    service('fightSynchronousEventDispatcher')->trigger(new class ('subscribers-optional') implements Event {
        public function __construct(public readonly string $value)
        {
        }
        public static function fromArray(array $data): static
        {
            return new self($data['value']);
        }
        public function toArray(): array
        {
            return ['value' => $this->value];
        }
    });

    $recordingHub = new class implements HubInterface {
        public ?Throwable $failure = null;
        /** @var list<array{string, string, bool}> */
        public array $updates = [];
        public function getPublicUrl(): string
        {
            return 'https://profile.test/.well-known/mercure';
        }
        public function getFactory(): ?Symfony\Component\Mercure\Jwt\TokenFactoryInterface
        {
            return null;
        }
        public function publish(Update $update): string
        {
            if ($this->failure !== null) {
                throw $this->failure;
            }
            $this->updates[] = [$update->getTopics()[0], $update->getData(), $update->isPrivate()];

            return 'production-profile-update';
        }
    };
    CoreServices::injectMock('fightMercureHub', $recordingHub);
    service('fightPublisher', false)->push('https://profile.test/public', 'public profile');
    service('fightPrivatePublisher', false)->pushPrivate('https://profile.test/private', 'private profile');
    productionAssert([
        ['https://profile.test/public', 'public profile', false],
        ['https://profile.test/private', 'private profile', true]
    ] === $recordingHub->updates, 'Publication services did not pass updates through the registered hub.');
    $recordingHub->failure = new RuntimeException('test hub unavailable');
    foreach (['fightPublisher', 'fightPrivatePublisher'] as $publisher) {
        $publicationFailure = null;
        try {
            if ($publisher === 'fightPublisher') {
                service($publisher)->push('https://profile.test/public', 'intercepted failure');
            } else {
                service($publisher)->pushPrivate('https://profile.test/private', 'intercepted failure');
            }
        } catch (\Fight\Common\Application\Socket\Exception\SocketException $failure) {
            $publicationFailure = $failure;
        }
        productionAssert(
            $publicationFailure?->getPrevious() === $recordingHub->failure,
            'Publication failure lost its cause or was swallowed.'
        );
    }
    productionAssert(count($recordingHub->updates) === 2, 'Failed publication was recorded as successful.');
} catch (RuntimeException $exception) {
    fwrite(STDERR, "Production profile check failed: {$exception->getMessage()}\n");

    exit(1);
}

fwrite(STDOUT, "Production credential guards and safe provider integration checks passed.\n");

/**
 * Rejects a failed safe production-profile expectation
 */
function productionAssert(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}
