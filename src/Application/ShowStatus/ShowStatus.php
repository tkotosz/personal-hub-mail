<?php

declare(strict_types=1);

namespace App\Application\ShowStatus;

use App\Application\ShowStatus\Component\ReadStatus;
use App\Application\ShowStatus\Data\MailStatus;
use App\Application\ShowStatus\Data\StatusQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the mailbox's state and the last messages announced. */
final readonly class ShowStatus
{
    /** @return Pipeline<StatusQuery, MailStatus, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(StatusQuery::class, 'Show status')
            ->pipe(ReadStatus::class);
    }
}
