<?php

declare(strict_types=1);

namespace App\Application\EstimateConversations;

use App\Application\EstimateConversations\Component\AskEstimate;
use App\Application\EstimateConversations\Data\EstimateQuery;
use App\Domain\NotConnected;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that tells about how many conversations match a search, as Gmail estimates it. */
final readonly class EstimateConversations
{
    /** @return Pipeline<EstimateQuery, int, NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EstimateQuery::class, 'Estimate conversations')
            ->pipe(AskEstimate::class);
    }
}
