<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/**
 * What mail knows of the owner's mailbox (one mailbox): how far its history has been read, what
 * Gmail announced last, the watch that makes Gmail announce new mail, and what went wrong last.
 * No message is kept here.
 */
final readonly class Mailbox
{
    /** Google asks for a watch at least every 7 days and suggests daily: renewed after a day. */
    public const int RENEW_AFTER_SECONDS = 86_400;
    /** A watch that failed is tried again after an hour (a connection granted is tried at once). */
    public const int RETRY_AFTER_SECONDS = 3_600;
    /** A read that failed (no connection, Gmail down) is tried again after a minute. */
    public const int READ_RETRY_SECONDS = 60;

    #[NoThrow]
    public function __construct(
        /** read up to here; null until the first watch gives the starting point */
        public ?HistoryId $historyId = null,
        /** the newest point Gmail announced */
        public ?HistoryId $notifiedHistoryId = null,
        public ?DateTimeImmutable $lastNotificationAt = null,
        public ?DateTimeImmutable $lastReadAt = null,
        /** set by a watch renewal: read the history once even without an announcement */
        public bool $readWanted = false,
        public ?DateTimeImmutable $watchedAt = null,
        public ?DateTimeImmutable $watchExpiresAt = null,
        public ?DateTimeImmutable $watchTriedAt = null,
        /** how many times the history was gone and the mail since the last read was listed instead */
        public int $gaps = 0,
        public ?DateTimeImmutable $lastGapAt = null,
        /** why the last watch or read failed (NotConnected's reason); null when the last one worked */
        public ?string $problem = null,
        public ?DateTimeImmutable $problemAt = null,
    ) {
    }

    /**
     * Whether there is history to read: Gmail announced a newer point, or a renewal asks for a read;
     * not within a minute of a read or watch that failed.
     */
    #[NoThrow]
    public function wantsReading(DateTimeImmutable $now): bool
    {
        if ($this->historyId === null) {
            return false;
        }
        if (
            $this->problemAt !== null
            && $now->getTimestamp() - $this->problemAt->getTimestamp() < self::READ_RETRY_SECONDS
        ) {
            return false;
        }

        return $this->readWanted
            || ($this->notifiedHistoryId !== null && $this->notifiedHistoryId->isAfter($this->historyId));
    }

    /** Whether the watch is due: none for a day, and no try in the last hour. */
    #[NoThrow]
    public function watchDue(DateTimeImmutable $now): bool
    {
        $at = $now->getTimestamp();
        $renew = $this->watchedAt === null || $at - $this->watchedAt->getTimestamp() >= self::RENEW_AFTER_SECONDS;
        $retry = $this->watchTriedAt === null
            || $at - $this->watchTriedAt->getTimestamp() >= self::RETRY_AFTER_SECONDS;

        return $renew && $retry;
    }
}
