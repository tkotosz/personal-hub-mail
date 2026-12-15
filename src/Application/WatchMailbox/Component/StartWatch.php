<?php

declare(strict_types=1);

namespace App\Application\WatchMailbox\Component;

use App\Application\WatchMailbox\Data\Watched;
use App\Application\WatchMailbox\Data\WatchRequest;
use App\Domain\Gmail;
use App\Domain\MailboxState;
use App\Domain\NotConnected;
use Psr\Clock\ClockInterface;

/**
 * The watch started when asked (or due), the try kept first, so a Gmail that is down is tried again
 * an hour later, not every minute. Gmail or the store being down throws.
 */
final readonly class StartWatch
{
    public function __construct(private Gmail $gmail, private MailboxState $mailbox, private ClockInterface $clock)
    {
    }

    public function __invoke(WatchRequest $request): Watched|NotConnected
    {
        $now = $this->clock->now();
        if ($request->onlyWhenDue && !$this->mailbox->current()->watchDue($now)) {
            return new Watched(null);
        }
        $this->mailbox->watchTried($now);
        $watch = $this->gmail->watch();
        if ($watch instanceof NotConnected) {
            $this->mailbox->failed($watch->reason, $now);

            return $watch;
        }
        $this->mailbox->watched($watch, $now);

        return new Watched($watch->expiresAt);
    }
}
