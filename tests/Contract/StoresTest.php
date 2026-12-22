<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ShowStatus\ReadModel\RecentMessages;
use App\Domain\Address;
use App\Domain\AttachmentInfo;
use App\Domain\HistoryId;
use App\Domain\LabelChange;
use App\Domain\MailboxState;
use App\Domain\MailMessage;
use App\Domain\ReceivedMessages;
use App\Domain\SentMail;
use App\Domain\UpdatedMessage;
use App\Domain\WatchStarted;
use App\Infrastructure\InMemory\InMemoryMailbox;
use App\Infrastructure\InMemory\InMemoryReceivedMessages;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresAnnouncements;
use App\Infrastructure\Postgres\PostgresMailbox;
use App\Infrastructure\Postgres\PostgresReceivedMessages;
use App\Tests\Support\TestLogger;
use Closure;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;

use function Safe\json_decode;

/**
 * A contract test: the same cases for the in-memory stores the application tests use and the
 * PostgreSQL ones the service runs on. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test`
 * sets it to the service's own database): each case in a schema of its own, dropped after it.
 */
final class StoresTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): array{MailboxState, ReceivedMessages&RecentMessages}}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): array => [new InMemoryMailbox(), new InMemoryReceivedMessages()]];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::postgres();

            return [
                new PostgresMailbox($pdo),
                new PostgresReceivedMessages($pdo, new EventRecorder(new PdoOutbox($pdo), 'mail')),
            ];
        }];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): array{MailboxState, ReceivedMessages&RecentMessages} $adapters */
    #[DataProvider('adapters')]
    public function testAnEmptyMailboxWaitsForItsFirstWatch(Closure $adapters): void
    {
        [$mailbox] = $adapters();

        $empty = $mailbox->current();

        self::assertNull($empty->historyId);
        self::assertNull($empty->watchedAt);
        self::assertSame(0, $empty->gaps);
        self::assertFalse($empty->readWanted);
    }

    /** @param Closure(): array{MailboxState, ReceivedMessages&RecentMessages} $adapters */
    #[DataProvider('adapters')]
    public function testTheFirstWatchSetsTheStartingPointALaterOneKeepsIt(Closure $adapters): void
    {
        [$mailbox] = $adapters();
        $mailbox->failed('not_granted', self::at('07:00'));

        $mailbox->watched(self::watch('1000', '2026-12-22T08:00:00Z'), self::at('08:00'));
        $mailbox->read(self::id('1005'), self::at('08:01'), false);
        $mailbox->watched(self::watch('2000', '2026-12-23T08:00:00Z'), self::at('09:00'));
        $state = $mailbox->current();

        self::assertSame('1005', $state->historyId?->asString(), 'a renewal keeps the point read up to');
        self::assertTrue($state->readWanted);
        self::assertEquals(self::at('09:00'), $state->watchedAt);
        self::assertEquals(self::at('2026-12-23T08:00:00Z', true), $state->watchExpiresAt);
        self::assertNull($state->problem);
        self::assertNull($state->problemAt);
    }

    /** @param Closure(): array{MailboxState, ReceivedMessages&RecentMessages} $adapters */
    #[DataProvider('adapters')]
    public function testTheNewestPointAnnouncedWinsAndAReadNeverGoesBack(Closure $adapters): void
    {
        [$mailbox] = $adapters();
        $mailbox->watched(self::watch('1000', '2026-12-22T08:00:00Z'), self::at('08:00'));

        $mailbox->notified(self::id('99999999999999999999'), self::at('08:01'));
        $mailbox->notified(self::id('1003'), self::at('08:02'));
        $mailbox->read(self::id('1010'), self::at('08:03'), false);
        $mailbox->read(self::id('1004'), self::at('08:04'), true);
        $state = $mailbox->current();

        self::assertSame('99999999999999999999', $state->notifiedHistoryId?->asString(), '20 digits are kept exactly');
        self::assertEquals(self::at('08:02'), $state->lastNotificationAt);
        self::assertSame('1010', $state->historyId?->asString());
        self::assertEquals(self::at('08:04'), $state->lastReadAt);
        self::assertFalse($state->readWanted);
        self::assertSame(1, $state->gaps);
        self::assertEquals(self::at('08:04'), $state->lastGapAt);
    }

    /** @param Closure(): array{MailboxState, ReceivedMessages&RecentMessages} $adapters */
    #[DataProvider('adapters')]
    public function testAProblemAndATryAreKept(Closure $adapters): void
    {
        [$mailbox] = $adapters();

        $mailbox->watchTried(self::at('08:00'));
        $mailbox->failed('failing', self::at('08:00:00.123'));
        $state = $mailbox->current();

        self::assertEquals(self::at('08:00'), $state->watchTriedAt);
        self::assertSame('failing', $state->problem);
        self::assertEquals(self::at('08:00:00.123'), $state->problemAt);
    }

    /** @param Closure(): array{MailboxState, ReceivedMessages&RecentMessages} $adapters */
    #[DataProvider('adapters')]
    public function testAMessageIsAnnouncedOnceAndListedNewestFirst(Closure $adapters): void
    {
        [, $received] = $adapters();

        self::assertTrue($received->announce(self::message('m1', '07:58'), self::at('08:00')));
        self::assertFalse($received->announce(self::message('m1', '07:58'), self::at('08:01')));
        self::assertTrue($received->announce(self::message('m2', '07:59'), self::at('08:02')));

        self::assertTrue($received->has('m1'));
        self::assertFalse($received->has('m3'));
        $recent = $received->recent(10);
        self::assertSame(['m2', 'm1'], array_map(static fn ($m) => $m->id, $recent));
        self::assertEquals(self::at('07:58'), $recent[1]->receivedAt);
        self::assertEquals(self::at('08:00'), $recent[1]->announcedAt);
        self::assertCount(1, $received->recent(1));
    }

    /** @param Closure(): array{MailboxState, ReceivedMessages&RecentMessages} $adapters */
    #[DataProvider('adapters')]
    public function testOldIdsAreForgotten(Closure $adapters): void
    {
        [, $received] = $adapters();
        $received->announce(self::message('m1', '07:00'), self::at('07:00'));
        $received->announce(self::message('m2', '08:00'), self::at('08:00'));

        self::assertSame(1, $received->forgetBefore(self::at('07:30')));

        self::assertFalse($received->has('m1'));
        self::assertTrue($received->has('m2'));
    }

    public function testTheAnnouncementIsRecordedWithTheIdInOneTransaction(): void
    {
        $pdo = self::postgres();
        $received = new PostgresReceivedMessages($pdo, new EventRecorder(new PdoOutbox($pdo), 'mail'));

        $received->announce(self::message('m1', '07:58'), self::at('08:00'));
        $received->announce(self::message('m1', '07:58'), self::at('08:01'));
        $pdo->beginTransaction();
        $received->announce(self::message('m2', '07:59'), self::at('08:02'));
        self::assertTrue($pdo->inTransaction(), 'it joins the transaction open');
        $pdo->rollBack();

        $rows = $pdo->query('SELECT type, event FROM outbox');
        $events = $rows === false ? [] : $rows->fetchAll(PDO::FETCH_ASSOC);
        self::assertCount(1, $events, 'once, and the rolled back one is gone with its id');
        self::assertFalse($received->has('m2'));
        $event = is_array($events[0]) && is_string($events[0]['event']) ? json_decode($events[0]['event'], true) : null;
        self::assertIsArray($event);
        self::assertSame('mail.message.received', $event['type'] ?? null);
        self::assertSame('m1', $event['subject'] ?? null);
        self::assertSame([
            'id' => 'm1',
            'threadId' => 't-m1',
            'from' => ['address' => 'ada@example.org', 'name' => 'Ada'],
            'to' => [['address' => 'owner@example.org', 'name' => null]],
            'subject' => 'Your bill',
            'receivedAt' => '2026-12-15T07:58:00.000Z',
            'labels' => ['INBOX', 'Bills'],
            'attachments' => [['name' => 'bill.pdf', 'mimeType' => 'application/pdf', 'size' => 1234]],
        ], $event['data'] ?? null);
    }

    private static function message(string $id, string $time): MailMessage
    {
        return new MailMessage(
            $id === '' ? throw new LogicException('no id') : $id,
            "t-$id",
            new Address('ada@example.org', 'Ada'),
            [new Address('owner@example.org')],
            'Your bill',
            self::at($time),
            ['INBOX', 'Bills'],
            [new AttachmentInfo('bill.pdf', 'application/pdf', 1234)],
            'Pay by Friday',
        );
    }

    public function testWhatChangedIsRecordedWithoutWhatTheMailSays(): void
    {
        $pdo = self::postgres();
        $announcements = new PostgresAnnouncements(
            $pdo,
            new EventRecorder(new PdoOutbox($pdo), 'mail'),
            new NullLogger(),
        );
        $change = LabelChange::from(false, true, ['Bills'], ['CATEGORY_UPDATES']);
        self::assertInstanceOf(LabelChange::class, $change);

        $announcements->changed(new UpdatedMessage('m1', ['Bills']), $change);
        $announcements->sent(new SentMail('m2'));

        // by type: the events of one change are recorded at the same moment, in no order of their own
        $rows = $pdo->query("SELECT event FROM outbox ORDER BY event::jsonb ->> 'type'");
        self::assertNotFalse($rows);
        $events = array_map(static function (mixed $event): array {
            $event = json_decode(is_string($event) ? $event : '', true);
            self::assertIsArray($event);

            return [$event['type'] ?? null, $event['subject'] ?? null, $event['data'] ?? null];
        }, $rows->fetchAll(PDO::FETCH_COLUMN));
        self::assertSame([
            ['mail.message.archived', 'm1', ['id' => 'm1']],
            ['mail.message.labeled', 'm1', ['id' => 'm1', 'added' => ['Bills'], 'removed' => ['CATEGORY_UPDATES']]],
            ['mail.message.sent', 'm2', ['id' => 'm2']],
        ], $events);
    }

    public function testMailSentStaysSentWhenItCannotBeAnnounced(): void
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $logger = new TestLogger();

        new PostgresAnnouncements($pdo, new EventRecorder(new PdoOutbox($pdo), 'mail'), $logger)
            ->sent(new SentMail('m2'));

        self::assertCount(1, $logger->warnings, 'it is logged, and nothing thrown');
        self::assertFalse($pdo->inTransaction());
    }

    private static function watch(string $historyId, string $expiresAt): WatchStarted
    {
        return new WatchStarted(self::id($historyId), self::at($expiresAt, true));
    }

    private static function id(string $digits): HistoryId
    {
        return HistoryId::from($digits) ?? throw new LogicException("$digits is no history id");
    }

    private static function at(string $time, bool $full = false): DateTimeImmutable
    {
        return new DateTimeImmutable($full ? $time : "2026-12-15T{$time}Z");
    }

    private static function postgres(): PDO
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS contract_test CASCADE; CREATE SCHEMA contract_test; '
            . 'SET search_path TO contract_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return self::$pdo;
    }
}
