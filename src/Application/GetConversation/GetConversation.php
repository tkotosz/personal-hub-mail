<?php

declare(strict_types=1);

namespace App\Application\GetConversation;

use App\Application\GetConversation\Component\FetchConversation;
use App\Application\GetConversation\Data\ConversationQuery;
use App\Domain\ConversationNotFound;
use App\Domain\FullConversation;
use App\Domain\NotConnected;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that reads one conversation from Gmail, every message in full. */
final readonly class GetConversation
{
    /** @return Pipeline<ConversationQuery, FullConversation, ConversationNotFound|NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ConversationQuery::class, 'Get conversation')
            ->pipe(FetchConversation::class);
    }
}
