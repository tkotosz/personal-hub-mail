<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\HistoryId;
use App\Domain\Mailbox;
use App\Domain\MailboxState;
use App\Domain\WatchStarted;
use DateTimeImmutable;

/** The mailbox's state in memory, column by column as the PostgreSQL row: for the application tests. */
final class InMemoryMailbox implements MailboxState
{
    private ?HistoryId $historyId = null;
    private ?HistoryId $notifiedHistoryId = null;
    private ?DateTimeImmutable $lastNotificationAt = null;
    private ?DateTimeImmutable $lastReadAt = null;
    private bool $readWanted = false;
    private ?DateTimeImmutable $watchedAt = null;
    private ?DateTimeImmutable $watchExpiresAt = null;
    private ?DateTimeImmutable $watchTriedAt = null;
    private int $gaps = 0;
    private ?DateTimeImmutable $lastGapAt = null;
    private ?string $problem = null;
    private ?DateTimeImmutable $problemAt = null;

    public function current(): Mailbox
    {
        return new Mailbox(
            $this->historyId,
            $this->notifiedHistoryId,
            $this->lastNotificationAt,
            $this->lastReadAt,
            $this->readWanted,
            $this->watchedAt,
            $this->watchExpiresAt,
            $this->watchTriedAt,
            $this->gaps,
            $this->lastGapAt,
            $this->problem,
            $this->problemAt,
        );
    }

    public function notified(HistoryId $historyId, DateTimeImmutable $at): void
    {
        $this->notifiedHistoryId = self::later($historyId, $this->notifiedHistoryId);
        $this->lastNotificationAt = $at;
    }

    public function read(HistoryId $upTo, DateTimeImmutable $at, bool $gap): void
    {
        $this->historyId = self::later($upTo, $this->historyId);
        $this->lastReadAt = $at;
        $this->readWanted = false;
        $this->problem = null;
        $this->problemAt = null;
        if ($gap) {
            ++$this->gaps;
            $this->lastGapAt = $at;
        }
    }

    public function watchTried(DateTimeImmutable $at): void
    {
        $this->watchTriedAt = $at;
    }

    public function watched(WatchStarted $watch, DateTimeImmutable $at): void
    {
        $this->watchedAt = $at;
        $this->watchExpiresAt = $watch->expiresAt;
        $this->readWanted = true;
        $this->problem = null;
        $this->problemAt = null;
        $this->historyId ??= $watch->historyId;
    }

    public function failed(string $problem, DateTimeImmutable $at): void
    {
        $this->problem = $problem;
        $this->problemAt = $at;
    }

    private static function later(HistoryId $new, ?HistoryId $before): HistoryId
    {
        return $before === null || $new->isAfter($before) ? $new : $before;
    }
}
