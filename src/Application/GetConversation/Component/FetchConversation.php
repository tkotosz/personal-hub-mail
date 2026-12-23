<?php

declare(strict_types=1);

namespace App\Application\GetConversation\Component;

use App\Application\GetConversation\Data\ConversationQuery;
use App\Domain\ConversationNotFound;
use App\Domain\Conversations;
use App\Domain\FullConversation;
use App\Domain\NotConnected;

/** The conversation read from Gmail. Gmail being down throws. */
final readonly class FetchConversation
{
    public function __construct(private Conversations $conversations)
    {
    }

    public function __invoke(ConversationQuery $query): FullConversation|ConversationNotFound|NotConnected
    {
        return $this->conversations->conversation($query->id);
    }
}
