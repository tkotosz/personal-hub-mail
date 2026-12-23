<?php

declare(strict_types=1);

namespace App\Application\ListConversations\Component;

use App\Application\ListConversations\Data\ConversationsQuery;
use App\Domain\ConversationBatch;
use App\Domain\Conversations;
use App\Domain\NotConnected;

/** The conversations found in Gmail, at most `MOST` at once: each one is read on its own. Gmail being down throws. */
final readonly class FindConversations
{
    /** the most conversations in one batch */
    private const int MOST = 50;

    public function __construct(private Conversations $conversations)
    {
    }

    public function __invoke(ConversationsQuery $query): ConversationBatch|NotConnected
    {
        return $this->conversations->search(
            $query->search,
            $query->labelIds,
            $query->exclude,
            max(1, min(self::MOST, $query->first)),
        );
    }
}
