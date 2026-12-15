<?php

declare(strict_types=1);

namespace App\Tests\Ports\Events;

use App\Application\WatchMailbox\Data\Watched;
use App\Application\WatchMailbox\Data\WatchRequest;
use App\Application\WatchMailbox\WatchMailbox;
use App\Presentation\Events\HandleEvent;
use App\Tests\TestContainer;
use CloudEvents\V1\CloudEvent;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/**
 * A port test of the way in for events: connections' events about a Gmail connection of mail's
 * made into the watch's command (once: a repeat is skipped), others left alone, and a use case
 * that broke thrown, so the message stays on the queue.
 */
final class HandleEventTest extends TestCase
{
    public function testGmailGrantedToMailStartsTheWatchOnce(): void
    {
        $received = [];
        $handle = self::handler(self::recording($received));
        $event = new CloudEvent('e1', 'connections', 'connections.grant.given', [
            'id' => 'c1',
            'provider' => 'gmail',
            'service' => 'mail',
        ], subject: 'c1');

        $handle($event);
        $handle($event);

        self::assertEquals([new WatchRequest(false)], $received);
    }

    public function testAGmailConnectionConnectedAgainWhileGrantedToMailStartsTheWatch(): void
    {
        $received = [];
        $handle = self::handler(self::recording($received));

        $handle(new CloudEvent('e1', 'connections', 'connections.connection.connected', [
            'id' => 'c1',
            'provider' => 'gmail',
            'account' => null,
            'services' => ['files', 'mail'],
        ], subject: 'c1'));

        self::assertEquals([new WatchRequest(false)], $received);
    }

    public function testOtherConnectionsAreLeftAlone(): void
    {
        $received = [];
        $handle = self::handler(self::recording($received));

        $handle(self::granted('e1', 'gmail', 'files'));
        $handle(self::granted('e2', 'strava', 'mail'));
        $handle(new CloudEvent('e3', 'connections', 'connections.connection.connected', [
            'provider' => 'gmail',
            'services' => ['notifier'],
        ]));

        self::assertSame([], $received);
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        $handle = self::handler(StandIn::giving(new BrokenPipe(new RuntimeException('Gmail down'), 'StartWatch')));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Gmail down');
        $handle(self::granted('e1', 'gmail', 'mail'));
    }

    private static function granted(string $id, string $provider, string $service): CloudEvent
    {
        return new CloudEvent($id, 'connections', 'connections.grant.given', [
            'provider' => $provider,
            'service' => $service,
        ]);
    }

    /**
     * @param list<WatchRequest> $received
     * @return Pipeline<WatchRequest, Watched, BrokenPipe>
     */
    private static function recording(array &$received): Pipeline
    {
        return Pipeline::for(WatchRequest::class)->pipe(
            static function (WatchRequest $request) use (&$received): Watched {
                $received[] = $request;

                return new Watched(null);
            },
        );
    }

    /** @param StandIn|Pipeline<WatchRequest, Watched, BrokenPipe> $watch */
    private static function handler(StandIn|Pipeline $watch): HandleEvent
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec(
            'CREATE TABLE processed_events (consumer TEXT, event_id TEXT, processed_at TEXT, '
            . 'PRIMARY KEY (consumer, event_id))',
        );

        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([WatchMailbox::class => $watch]),
            Deduplication::class => new Deduplication($pdo),
        ])->get(HandleEvent::class);
    }
}
