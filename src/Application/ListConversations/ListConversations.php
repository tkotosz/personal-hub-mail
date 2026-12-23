<?php

declare(strict_types=1);

namespace App\Application\ListConversations;

use App\Application\ListConversations\Component\FindConversations;
use App\Application\ListConversations\Data\ConversationsQuery;
use App\Domain\ConversationBatch;
use App\Domain\NotConnected;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that finds the newest conversations to sort, a batch at a time. */
final readonly class ListConversations
{
    /** @return Pipeline<ConversationsQuery, ConversationBatch, NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ConversationsQuery::class, 'List conversations')
            ->pipe(FindConversations::class);
    }
}
