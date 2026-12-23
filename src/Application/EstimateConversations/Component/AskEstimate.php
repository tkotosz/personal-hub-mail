<?php

declare(strict_types=1);

namespace App\Application\EstimateConversations\Component;

use App\Application\EstimateConversations\Data\EstimateQuery;
use App\Domain\Conversations;
use App\Domain\NotConnected;

/** Gmail's estimate. Gmail being down throws. */
final readonly class AskEstimate
{
    public function __construct(private Conversations $conversations)
    {
    }

    public function __invoke(EstimateQuery $query): int|NotConnected
    {
        return $this->conversations->estimate($query->search, $query->labelIds);
    }
}
