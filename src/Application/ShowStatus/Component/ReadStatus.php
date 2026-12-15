<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\Component;

use App\Application\ShowStatus\Data\MailStatus;
use App\Application\ShowStatus\Data\StatusQuery;
use App\Application\ShowStatus\ReadModel\RecentMessages;
use App\Domain\MailboxState;

/** The state and the last messages read. The store can be down: that throws. */
final readonly class ReadStatus
{
    public function __construct(private MailboxState $mailbox, private RecentMessages $messages)
    {
    }

    public function __invoke(StatusQuery $query): MailStatus
    {
        return new MailStatus($this->mailbox->current(), $this->messages->recent($query->recent));
    }
}
