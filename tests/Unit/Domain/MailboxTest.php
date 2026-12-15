<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\HistoryId;
use App\Domain\Mailbox;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The edges of the mailbox's two clocks: when to read, when to watch. */
final class MailboxTest extends TestCase
{
    public function testNothingIsReadBeforeTheFirstWatch(): void
    {
        $neverWatched = new Mailbox(notifiedHistoryId: HistoryId::from('5'), readWanted: true);

        self::assertFalse($neverWatched->wantsReading(self::at('08:00:00')));
    }

    public function testAReadIsWantedForANewerPointOrARenewal(): void
    {
        $now = self::at('08:00:00');

        self::assertFalse(new Mailbox(HistoryId::from('5'), HistoryId::from('5'))->wantsReading($now));
        self::assertTrue(new Mailbox(HistoryId::from('5'), HistoryId::from('6'))->wantsReading($now));
        self::assertFalse(new Mailbox(HistoryId::from('6'), HistoryId::from('5'))->wantsReading($now));
        self::assertTrue(new Mailbox(HistoryId::from('5'), readWanted: true)->wantsReading($now));
    }

    public function testAProblemHoldsReadingForAMinute(): void
    {
        $mailbox = new Mailbox(
            HistoryId::from('5'),
            HistoryId::from('6'),
            problem: 'unavailable',
            problemAt: self::at('08:00:00'),
        );

        self::assertFalse($mailbox->wantsReading(self::at('08:00:59')));
        self::assertTrue($mailbox->wantsReading(self::at('08:01:00')));
    }

    public function testTheWatchIsDueADayAfterTheLastAndAnHourAfterATry(): void
    {
        self::assertTrue(new Mailbox()->watchDue(self::at('08:00:00')));
        $watched = new Mailbox(watchedAt: self::at('08:00:00'), watchTriedAt: self::at('08:00:00'));
        self::assertFalse($watched->watchDue(new DateTimeImmutable('2026-12-16T07:59:59Z')));
        self::assertTrue($watched->watchDue(new DateTimeImmutable('2026-12-16T08:00:00Z')));
        $tried = new Mailbox(watchTriedAt: self::at('08:00:00'));
        self::assertFalse($tried->watchDue(self::at('08:59:59')));
        self::assertTrue($tried->watchDue(self::at('09:00:00')));
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-12-15T{$time}Z");
    }
}
