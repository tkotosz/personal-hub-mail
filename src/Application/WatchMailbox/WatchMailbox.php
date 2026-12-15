<?php

declare(strict_types=1);

namespace App\Application\WatchMailbox;

use App\Application\WatchMailbox\Component\StartWatch;
use App\Application\WatchMailbox\Data\WatchRequest;
use App\Application\WatchMailbox\Data\Watched;
use App\Domain\NotConnected;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case that keeps Gmail announcing new mail: the watch started or renewed (daily by the
 * worker, at once when Gmail is granted to mail, or by hand), then the history read once, which
 * closes any gap a dropped announcement left.
 */
final readonly class WatchMailbox
{
    /** @return Pipeline<WatchRequest, Watched, NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(WatchRequest::class, 'Watch mailbox')
            ->pipe(StartWatch::class);
    }
}
