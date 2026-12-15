<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use AMQPChannel;
use App\Application\ForgetAnnounced\Data\PurgeRound;
use App\Application\ForgetAnnounced\ForgetAnnounced;
use App\Application\ReadNewMail\Data\ReadRound;
use App\Application\ReadNewMail\ReadNewMail;
use App\Application\WatchMailbox\Data\WatchRequest;
use App\Application\WatchMailbox\WatchMailbox;
use App\Domain\NotConnected;
use App\Presentation\Events\HandleEvent;
use App\Presentation\Events\Subscriptions;
use Generator;
use OpenTelemetry\Context\Context;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpConsumer;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpPublisher;
use Tkotosz\CloudEventsOutbox\Pdo\OutboxRelay;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;
use Turnout\Pipelines;

/**
 * The worker's rounds, until asked to stop: the outbox sent to the broker, the events waiting on
 * the service's queue handled, and the mailbox's history read when Gmail announced something (a
 * round every 2 seconds when idle: new mail is announced within seconds). Once a minute the watch
 * is renewed when due (daily); once a day the old message ids are forgotten. A round that fails
 * is logged and the next one tries again (a broker restarting, a database busy). After each round
 * it reports, so a stop (Ctrl+C, SIGTERM from `docker stop`) ends it between rounds.
 */
final readonly class Work
{
    public function __construct(
        private PDO $pdo,
        private AMQPChannel $channel,
        private HandleEvent $handle,
        private Pipelines $pipelines,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /** @return Generator<int, Round, mixed, Outcome> */
    #[Effects]
    public function __invoke(WorkerInput $input): Generator
    {
        $relay = new OutboxRelay($this->pdo, new AmqpPublisher($this->channel));
        $consumer = new AmqpConsumer($this->channel, Subscriptions::QUEUE, Subscriptions::PATTERNS);
        $failed = new FailedRounds();
        $minute = '';
        $day = '';
        for ($round = 1;; ++$round) {
            $now = $this->clock->now();
            $scheduledDue = $now->format('Y-m-d H:i') !== $minute;
            $newDay = $now->format('Y-m-d') !== $day;
            $minute = $now->format('Y-m-d H:i');
            $day = $now->format('Y-m-d');
            $result = $this->round($relay, $consumer, $scheduledDue, $newDay);
            if ($result === null && $failed->oneMore()) {
                $this->logger->error('Worker rounds failed in a row: stopping, to start again with new connections', [
                    'rounds' => $failed->inARow(),
                ]);

                return Outcome::failure(
                    "{$failed->inARow()} rounds failed in a row: stopping, so the container starts again with new"
                    . ' connections',
                );
            }
            if ($result !== null) {
                $failed->none();
            }
            [$sent, $handled] = $result ?? [0, 0];
            if ($input->once || (yield from Ask::for(new Round($round, $sent, $handled))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $round rounds");
            }
            if ($sent === 0 && $handled === 0) {
                sleep($input->pause);
            }
        }
    }

    /**
     * The scheduled jobs: the watch renewed when due (every minute), the purge (once a day, and at
     * the start). Their failures are logged; the next minute or day tries again.
     */
    private function scheduled(bool $newDay): void
    {
        $watched = $this->pipelines->run(WatchMailbox::class, new WatchRequest(true));
        if ($watched instanceof BrokenPipe) {
            $this->logger->error('Renewing the Gmail watch failed: {message}', [
                'message' => $watched->exception->getMessage(),
            ]);
        } elseif ($watched instanceof NotConnected) {
            $this->logger->warning('No Gmail watch: {reason}', ['reason' => $watched->reason]);
        } elseif ($watched->expiresAt !== null) {
            $this->logger->info('Gmail watch renewed', ['expiresAt' => $watched->expiresAt->format(DATE_ATOM)]);
        }
        if ($newDay) {
            $forgotten = $this->pipelines->run(ForgetAnnounced::class, new PurgeRound());
            if ($forgotten instanceof BrokenPipe) {
                $this->logger->error('Forgetting old message ids failed: {message}', [
                    'message' => $forgotten->exception->getMessage(),
                ]);
            } else {
                $this->logger->info('Forgot old message ids', ['count' => $forgotten->count]);
            }
        }
    }

    /**
     * The history read when Gmail announced something: how many messages were announced. Gmail
     * down is logged, not a failed round (the database and the broker are fine): the mailbox waits a
     * minute before the next try.
     */
    private function readNewMail(): int
    {
        $read = $this->pipelines->run(ReadNewMail::class, new ReadRound());
        if ($read instanceof BrokenPipe) {
            $this->logger->error('Reading new mail failed: {message}', ['message' => $read->exception->getMessage()]);

            return 0;
        }
        if ($read instanceof NotConnected) {
            $this->logger->warning('New mail not read: {reason}', ['reason' => $read->reason]);

            return 0;
        }
        if ($read->read) {
            $this->logger->info('New mail read', ['announced' => $read->announced, 'gap' => $read->gap]);
        }
        if ($read->skipped !== []) {
            // the ids only: what a message says is never logged
            $this->logger->warning('Messages skipped: Gmail\'s answer could not be read', ['ids' => $read->skipped]);
        }

        return $read->announced;
    }

    /**
     * A round on the root context: the scheduled jobs when due, then the outbox, the events and the
     * new mail. Its spans (the use cases' runs, the outbox's queries, an event's consumer span) start
     * traces of their own, and its log lines name no trace. The worker's run has a span too (the
     * container's Observer), open as long as the worker runs: a round inside it would make the
     * worker's whole life one trace.
     *
     * @return array{int, int}|null how many events it sent, and handled; null when the round failed
     */
    private function round(OutboxRelay $relay, AmqpConsumer $consumer, bool $scheduledDue, bool $newDay): ?array
    {
        $scope = Context::getRoot()->activate();
        try {
            if ($scheduledDue) {
                $this->scheduled($newDay);
            }

            return $this->sendAndHandle($relay, $consumer);
        } finally {
            $scope->detach();
        }
    }

    /** @return array{int, int}|null how many events it sent, and handled; null when the round failed */
    private function sendAndHandle(OutboxRelay $relay, AmqpConsumer $consumer): ?array
    {
        $sent = 0;
        $handled = 0;
        try {
            // at most 100 of each a round, so a stop never waits long
            $sent = $relay->relay(100);
            $handled = $consumer->receive($this->handle, 100) + $this->readNewMail();
        } catch (Throwable $exception) {
            $this->logger->error(
                'A worker round failed: {message}',
                ['message' => $exception->getMessage(), 'exception' => $exception],
            );

            return null;
        }
        if ($sent > 0 || $handled > 0) {
            $this->logger->info('Worker round', ['sent' => $sent, 'handled' => $handled]);
        }

        return [$sent, $handled];
    }
}
