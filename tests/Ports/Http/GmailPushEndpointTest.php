<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\TakePush\Data\PushReceived;
use App\Application\TakePush\Data\Taken;
use App\Application\TakePush\Error\NoNotification;
use App\Application\TakePush\Error\NotFromGmail;
use App\Application\TakePush\TakePush;
use App\Domain\HistoryId;
use App\Presentation\Http\Push\GmailPushEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

use function Safe\json_encode;

/**
 * A port test: the push endpoint on requests, a stand-in in place of its use case. It checks the
 * translation only: the Pub/Sub body and the Authorization header read into the command, and each
 * result answered (204, 401; a store down leaves the endpoint as a 500).
 */
final class GmailPushEndpointTest extends TestCase
{
    public function testThePushIsTheCommandAndATakenPushIs204(): void
    {
        $take = StandIn::giving(new Taken(HistoryId::from('9876543210') ?? throw new LogicException()));

        $answer = self::send(
            self::push('Bearer token', ['emailAddress' => 'owner@example.org', 'historyId' => 9876543210]),
            $take,
        );

        self::assertEquals(new PushReceived('Bearer token', '9876543210'), $take->received());
        self::assertSame(204, Responses::status($answer));
    }

    public function testAHistoryIdWrittenAsTextIsRead(): void
    {
        $take = StandIn::giving(new Taken(HistoryId::from('12') ?? throw new LogicException()));

        self::send(self::push('Bearer token', ['historyId' => '12']), $take);

        self::assertEquals(new PushReceived('Bearer token', '12'), $take->received());
    }

    public function testABodyWithoutAHistoryIdGivesNone(): void
    {
        $take = StandIn::giving(new NoNotification());

        $answer = self::send(Requests::json('/hooks/gmail', ['message' => ['data' => 'not base64!']]), $take);

        self::assertEquals(new PushReceived('', null), $take->received());
        // a push without a point is taken, so Pub/Sub stops sending it
        self::assertSame(204, Responses::status($answer));
    }

    public function testAPushNotFromGmailIs401(): void
    {
        $answer = self::send(self::push('Bearer forged', ['historyId' => '1']), StandIn::giving(new NotFromGmail()));

        self::assertSame(401, Responses::status($answer));
    }

    public function testAStoreThatIsDownLeavesTheEndpoint(): void
    {
        $answer = self::send(
            self::push('Bearer token', ['historyId' => '1']),
            StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'KeepNotification')),
        );

        // answered 500 by the application, and sent again by Pub/Sub
        self::assertInstanceOf(BrokenPipe::class, $answer);
    }

    public function testOnlyAPostToTheHookIsTaken(): void
    {
        $answer = self::send(Requests::get('/hooks/gmail'), StandIn::giving(new NotFromGmail()));

        self::assertInstanceOf(NotAccepted::class, $answer);
    }

    /** @param array<string, mixed> $notification */
    private static function push(string $authorization, array $notification): ServerRequestInterface
    {
        return Requests::json('/hooks/gmail', [
            'message' => [
                'data' => base64_encode(json_encode($notification)),
                'messageId' => '2070443601311540',
                'publishTime' => '2026-12-15T08:00:00.000Z',
            ],
            'subscription' => 'projects/example/subscriptions/gmail-push-hub',
        ])->withHeader('authorization', $authorization);
    }

    private static function send(ServerRequestInterface $request, StandIn $take): mixed
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([TakePush::class => $take]),
        ]);

        return $container->get(Pipelines::class)->resolve(GmailPushEndpoint::class)($request);
    }
}
