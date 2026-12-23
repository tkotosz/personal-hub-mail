<?php

declare(strict_types=1);

use App\Application\ShowStatus\ReadModel\RecentMessages;
use App\Domain\Announcements;
use App\Domain\Conversations;
use App\Domain\Files;
use App\Domain\Gmail;
use App\Domain\MailboxState;
use App\Domain\PushSender;
use App\Domain\ReceivedMessages;
use App\Domain\Senders;
use App\Infrastructure\Events\CorrelationIdExtension;
use App\Infrastructure\Files\HttpFiles;
use App\Infrastructure\Google\ApcuMemory;
use App\Infrastructure\Google\GmailApi;
use App\Infrastructure\Google\GooglePushSender;
use App\Infrastructure\Google\HttpConversations;
use App\Infrastructure\Google\HttpGmail;
use App\Infrastructure\Google\SharedMemory;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresAnnouncements;
use App\Infrastructure\Postgres\PostgresMailbox;
use App\Infrastructure\Postgres\PostgresReceivedMessages;
use App\Infrastructure\Senders\HttpSenders;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\Middleware;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Actor\Actor;
use PersonalHub\Sdk\Actor\ActorExtension;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpUrl;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\CloudEventsOutbox\TraceContext;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables (README, "The image").

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (README, \"The image\")");
// a setting that may be left empty (Gmail's push where it is not set up), or has a default
$optional = static fn (Container $c, string $name, string $default = ''): string => $c->get(Environment::class)
    ->variable($name) ?? $default;

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database and the message broker (the broker only for the worker and the migrations)
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    AMQPChannel::class => static fn (Container $c): AMQPChannel => AmqpUrl::channel(
        $required($c, 'MESSAGE_BROKER_URL'),
    ),

    // the mailbox's state and the messages announced, in PostgreSQL
    MailboxState::class => PostgresMailbox::class,
    ReceivedMessages::class => PostgresReceivedMessages::class,
    RecentMessages::class => PostgresReceivedMessages::class,
    Announcements::class => PostgresAnnouncements::class,
    ClockInterface::class => SystemClock::class,
    // the owner's Gmail with the token of the connection granted to mail (personal-hub's
    // connections service), the Pub/Sub topic its watch announces to, and the push's sender
    HttpClientInterface::class => static fn (): HttpClientInterface => HttpClient::create(),
    Connections::class => static fn (Container $c): Connections => new Connections(
        $c->get(HttpClientInterface::class),
        $required($c, 'SERVICE_TOKEN'),
        $c->get(ClockInterface::class),
        $optional($c, 'CONNECTIONS_URL', 'http://connections:8080'),
    ),
    // the access token between requests, in the server's memory only (GmailToken)
    SharedMemory::class => ApcuMemory::class,
    Gmail::class => static fn (Container $c): Gmail => new HttpGmail(
        $c->get(GmailApi::class),
        $optional($c, 'MAIL_PUBSUB_TOPIC'),
    ),
    Conversations::class => HttpConversations::class,
    // the senders' servers, for unsubscribing: their addresses come from mail, so never a private one
    Senders::class => static fn (): Senders => new HttpSenders(
        new NoPrivateNetworkHttpClient(HttpClient::create()),
    ),
    PushSender::class => static fn (Container $c): PushSender => new GooglePushSender(
        $c->get(HttpClientInterface::class),
        $optional($c, 'MAIL_PUSH_AUDIENCE'),
        $optional($c, 'MAIL_PUSH_SENDER'),
        GooglePushSender::GOOGLE_KEYS,
        $c->get(LoggerInterface::class),
    ),
    // the hub's files, for attachments (mail's own folder, mail/)
    Files::class => static fn (Container $c): Files => new HttpFiles(
        $c->get(HttpClientInterface::class),
        $required($c, 'SERVICE_TOKEN'),
        $optional($c, 'FILES_URL', 'http://files:8080'),
    ),

    // events: recorded in the outbox table in the change's transaction, with the trace and the
    // request's correlation id; handled once per event (Deduplication)
    EventRecorder::class => static fn (Container $c): EventRecorder => new EventRecorder(
        new PdoOutbox($c->get(PDO::class)),
        'mail',
        [new TraceContext(), $c->get(CorrelationIdExtension::class), $c->get(ActorExtension::class)],
    ),
    // who does what is being done (personal-hub contract/events.md): the request's client, or
    // `system` outside a request
    Actor::class => static fn (): Actor => new Actor(),
    Deduplication::class => static fn (Container $c): Deduplication => new Deduplication($c->get(PDO::class)),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'mail',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'mail'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume where it runs). The tests keep none (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (the OTEL_* settings): a run's span
    // is a child of the span current when it starts (the request's, an event's consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
