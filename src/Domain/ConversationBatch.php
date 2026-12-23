<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** Conversations found, newest first, and whether there are more. */
final readonly class ConversationBatch
{
    /**
     * @param list<Conversation> $conversations
     */
    #[NoThrow]
    public function __construct(public array $conversations, public bool $more)
    {
    }
}
