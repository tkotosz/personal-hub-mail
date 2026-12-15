<?php

declare(strict_types=1);

namespace App\Presentation\Events;

use App\Application\WatchMailbox\Data\WatchRequest;
use App\Application\WatchMailbox\WatchMailbox;
use CloudEvents\V1\CloudEventInterface;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The way in for events: each event the worker takes from the queue, handled once (deduplicated by
 * its id, in the work's transaction), inside a consumer span that continues the trace of the
 * change that recorded it. A Gmail connection granted to mail, or connected again while granted to
 * it, starts the watch now. A use case's `BrokenPipe` throws, so the message goes back on the queue
 * and is tried again in a later round; NotConnected is kept as the mailbox's problem.
 */
final readonly class HandleEvent
{
    public function __construct(
        private Pipelines $pipelines,
        private Deduplication $once,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws Throwable what the work throws: the event stays on the queue */
    public function __invoke(CloudEventInterface $event): void
    {
        $parent = TraceContextPropagator::getInstance()->extract(array_filter([
            'traceparent' => $event->getExtension('traceparent'),
            'tracestate' => $event->getExtension('tracestate'),
        ], is_string(...)));
        $span = Globals::tracerProvider()->getTracer('mail')
            ->spanBuilder('consume ' . $event->getType())
            ->setSpanKind(SpanKind::KIND_CONSUMER)
            ->setParent($parent)
            ->startSpan();
        $scope = $span->activate();
        try {
            $ran = $this->once->once(Subscriptions::QUEUE, $event, $this->work(...));
            $this->logger->info($ran ? 'Event handled' : 'Event seen before: skipped', [
                'eventType' => $event->getType(),
                'eventId' => $event->getId(),
            ]);
        } catch (Throwable $exception) {
            $span->recordException($exception);
            $span->setStatus(StatusCode::STATUS_ERROR, $exception->getMessage());
            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    /** @throws RuntimeException when Gmail or the store is down */
    private function work(CloudEventInterface $event): void
    {
        if (!self::forMail($event)) {
            return;
        }
        $result = $this->pipelines->run(WatchMailbox::class, new WatchRequest(false));
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException(
                "Handling {$event->getType()} broke: {$result->exception->getMessage()}",
                0,
                $result->exception,
            );
        }
    }

    /** Whether the event is about a Gmail connection mail has (connections' events, contract/connections.md). */
    private static function forMail(CloudEventInterface $event): bool
    {
        $data = $event->getData();
        if (!is_array($data) || ($data['provider'] ?? null) !== Subscriptions::PROVIDER) {
            return false;
        }

        return match ($event->getType()) {
            'connections.grant.given' => ($data['service'] ?? null) === Subscriptions::QUEUE,
            'connections.connection.connected' => is_array($data['services'] ?? null)
                && in_array(Subscriptions::QUEUE, $data['services'], true),
            default => false, // bound by mistake: nothing to do
        };
    }
}
