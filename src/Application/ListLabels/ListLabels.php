<?php

declare(strict_types=1);

namespace App\Application\ListLabels;

use App\Application\ListLabels\Component\ReadLabels;
use App\Application\ListLabels\Data\LabelsQuery;
use App\Domain\Label;
use App\Domain\NotConnected;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that lists the labels the owner made. */
final readonly class ListLabels
{
    /** @return Pipeline<LabelsQuery, list<Label>, NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LabelsQuery::class, 'List labels')
            ->pipe(ReadLabels::class);
    }
}
