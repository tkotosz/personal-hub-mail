<?php

declare(strict_types=1);

namespace App\Application\ForgetAnnounced;

use App\Application\ForgetAnnounced\Component\ForgetOld;
use App\Application\ForgetAnnounced\Data\Forgotten;
use App\Application\ForgetAnnounced\Data\PurgeRound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The daily purge: the ids of messages announced more than 30 days ago forgotten. */
final readonly class ForgetAnnounced
{
    /** @return Pipeline<PurgeRound, Forgotten, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PurgeRound::class, 'Forget announced')
            ->pipe(ForgetOld::class);
    }
}
