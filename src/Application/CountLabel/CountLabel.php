<?php

declare(strict_types=1);

namespace App\Application\CountLabel;

use App\Application\CountLabel\Component\ReadCount;
use App\Application\CountLabel\Data\LabelQuery;
use App\Domain\LabelCount;
use App\Domain\LabelNotFound;
use App\Domain\NotConnected;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that counts the conversations of a label exactly, one of Gmail's own (INBOX) too. */
final readonly class CountLabel
{
    /** @return Pipeline<LabelQuery, LabelCount, LabelNotFound|NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LabelQuery::class, 'Count label')
            ->pipe(ReadCount::class);
    }
}
