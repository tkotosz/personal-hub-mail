<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\HistoryId;
use App\Domain\Mailbox;
use App\Domain\MailboxState;
use App\Domain\WatchStarted;
use DateTimeImmutable;

/** The mailbox's state in memory: for the application tests. */
final class InMemoryMailbox implements MailboxState
{
    private Mailbox $mailbox;

    public function __construct()
    {
        $this->mailbox = new Mailbox();
    }

    public function current(): Mailbox
    {
        return $this->mailbox;
    }

    public function notified(HistoryId $historyId, DateTimeImmutable $at): void
    {
        $before = $this->mailbox->notifiedHistoryId;
        $this->change([
            'notifiedHistoryId' => $before === null || $historyId->isAfter($before) ? $historyId : $before,
            'lastNotificationAt' => $at,
        ]);
    }

    public function read(HistoryId $upTo, DateTimeImmutable $at, bool $gap): void
    {
        $before = $this->mailbox->historyId;
        $this->change([
            'historyId' => $before === null || $upTo->isAfter($before) ? $upTo : $before,
            'lastReadAt' => $at,
            'readWanted' => false,
            'problem' => null,
            'problemAt' => null,
            ...($gap ? ['gaps' => $this->mailbox->gaps + 1, 'lastGapAt' => $at] : []),
        ]);
    }

    public function watchTried(DateTimeImmutable $at): void
    {
        $this->change(['watchTriedAt' => $at]);
    }

    public function watched(WatchStarted $watch, DateTimeImmutable $at): void
    {
        $this->change([
            'watchedAt' => $at,
            'watchExpiresAt' => $watch->expiresAt,
            'readWanted' => true,
            'problem' => null,
            'problemAt' => null,
            'historyId' => $this->mailbox->historyId ?? $watch->historyId,
        ]);
    }

    public function failed(string $problem, DateTimeImmutable $at): void
    {
        $this->change(['problem' => $problem, 'problemAt' => $at]);
    }

    /** @param array<string, mixed> $changes the Mailbox constructor's parameters that change */
    private function change(array $changes): void
    {
        /** @var Mailbox $mailbox the parameters are the Mailbox's own */
        $mailbox = new Mailbox(...[...get_object_vars($this->mailbox), ...$changes]);
        $this->mailbox = $mailbox;
    }
}
