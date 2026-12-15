<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * Where the mailbox's state is kept. Each change is one narrow write, so a push recorded while the
 * worker reads is never lost. It can be down, as a database can: that throws.
 */
interface MailboxState
{
    /** @throws RuntimeException the store is down */
    public function current(): Mailbox;

    /**
     * Gmail announced a point in the history: kept when it is newer than the one announced before.
     *
     * @throws RuntimeException the store is down
     */
    public function notified(HistoryId $historyId, DateTimeImmutable $at): void;

    /**
     * The history read up to the point given (a gap: the mail since the last read listed instead).
     * Clears the read a renewal asked for, and the problem.
     *
     * @throws RuntimeException the store is down
     */
    public function read(HistoryId $upTo, DateTimeImmutable $at, bool $gap): void;

    /** @throws RuntimeException the store is down */
    public function watchTried(DateTimeImmutable $at): void;

    /**
     * A watch started or renewed: its expiry kept, a read asked for (to close any gap), the problem
     * cleared; the history read from the watch's point on when nothing was read before.
     *
     * @throws RuntimeException the store is down
     */
    public function watched(WatchStarted $watch, DateTimeImmutable $at): void;

    /** @throws RuntimeException the store is down */
    public function failed(string $problem, DateTimeImmutable $at): void;
}
