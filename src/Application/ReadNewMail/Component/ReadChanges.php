<?php

declare(strict_types=1);

namespace App\Application\ReadNewMail\Component;

use App\Application\ReadNewMail\Data\MailRead;
use App\Application\ReadNewMail\Data\ReadRound;
use App\Domain\AddedMessage;
use App\Domain\Gmail;
use App\Domain\HistoryExpired;
use App\Domain\HistoryId;
use App\Domain\MailboxState;
use App\Domain\MailMessage;
use App\Domain\NotConnected;
use App\Domain\ReceivedMessages;
use App\Domain\UnreadableMessage;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * The history read when there is some to read, each added message that is new mail announced once,
 * the point read up to kept. Without a connection the problem is kept and nothing read. Gmail or
 * the store being down throws, kept as the problem first; a round a minute later tries again from
 * the same point.
 */
final readonly class ReadChanges
{
    /** where nothing was read before a gap, the mail of the last week is listed */
    private const string GAP_FALLBACK = '-7 days';
    /** a margin before the last read, for mail Gmail dated a little earlier */
    private const string GAP_MARGIN = '-1 hour';

    public function __construct(
        private Gmail $gmail,
        private MailboxState $mailbox,
        private ReceivedMessages $received,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ReadRound $round): MailRead|NotConnected
    {
        $mailbox = $this->mailbox->current();
        if ($mailbox->historyId === null || !$mailbox->wantsReading($this->clock->now())) {
            return new MailRead(false);
        }
        try {
            return $this->readFrom($mailbox->historyId, $mailbox->lastReadAt);
        } catch (Throwable $exception) {
            // Gmail (or connections) down: kept as the problem, so the next try waits a minute
            $this->mailbox->failed('unavailable', $this->clock->now());
            throw $exception;
        }
    }

    /** @throws Throwable Gmail, connections or the store is down */
    private function readFrom(HistoryId $historyId, ?DateTimeImmutable $lastReadAt): MailRead|NotConnected
    {
        $changes = $this->gmail->history($historyId);
        if ($changes instanceof NotConnected) {
            return $this->failed($changes);
        }
        $gap = $changes instanceof HistoryExpired;
        if ($gap) {
            $current = $this->gmail->currentHistoryId();
            if ($current instanceof NotConnected) {
                return $this->failed($current);
            }
            $since = ($lastReadAt ?? $this->clock->now()->modify(self::GAP_FALLBACK))
                ->modify(self::GAP_MARGIN);
            $added = $this->gmail->receivedSince($since);
            if ($added instanceof NotConnected) {
                return $this->failed($added);
            }
            $upTo = $current;
        } else {
            $added = $changes->added;
            $upTo = $changes->newest;
        }
        $announced = $this->announce($added);
        if ($announced instanceof NotConnected) {
            return $this->failed($announced);
        }
        $this->mailbox->read(self::later($upTo, $historyId), $this->clock->now(), $gap);

        return new MailRead(true, $announced[0], $gap, $announced[1]);
    }

    /**
     * @param list<AddedMessage> $added
     * @return array{int, list<string>}|NotConnected how many were announced, the ids skipped as unreadable
     */
    private function announce(array $added): array|NotConnected
    {
        $announced = 0;
        $skipped = [];
        foreach ($added as $message) {
            if (!$message->isNewMail() || $this->received->has($message->id)) {
                continue;
            }
            $read = $this->gmail->message($message->id);
            if ($read instanceof NotConnected) {
                return $read;
            }
            if ($read instanceof UnreadableMessage) {
                $skipped[] = $read->id;
                continue;
            }
            // gone already (deleted for good), or a draft or sent mail by its labels now
            if (!$read instanceof MailMessage || !$read->isNewMail()) {
                continue;
            }
            $announced += $this->received->announce($read, $this->clock->now()) ? 1 : 0;
        }

        return [$announced, $skipped];
    }

    /** The history never goes back: the later of the two points. */
    private static function later(HistoryId $read, HistoryId $before): HistoryId
    {
        return $before->isAfter($read) ? $before : $read;
    }

    private function failed(NotConnected $problem): NotConnected
    {
        $this->mailbox->failed($problem->reason, $this->clock->now());

        return $problem;
    }
}
