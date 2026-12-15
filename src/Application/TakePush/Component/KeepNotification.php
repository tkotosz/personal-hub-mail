<?php

declare(strict_types=1);

namespace App\Application\TakePush\Component;

use App\Application\TakePush\Data\Sender;
use App\Application\TakePush\Data\Taken;
use App\Application\TakePush\Error\NoNotification;
use App\Domain\HistoryId;
use App\Domain\MailboxState;
use Psr\Clock\ClockInterface;

/** The point in the history kept (the newest one announced wins). The store can be down: that throws. */
final readonly class KeepNotification
{
    public function __construct(private MailboxState $mailbox, private ClockInterface $clock)
    {
    }

    public function __invoke(Sender $push): Taken|NoNotification
    {
        $historyId = $push->historyId === null ? null : HistoryId::from($push->historyId);
        if ($historyId === null) {
            return new NoNotification();
        }
        $this->mailbox->notified($historyId, $this->clock->now());

        return new Taken($historyId);
    }
}
