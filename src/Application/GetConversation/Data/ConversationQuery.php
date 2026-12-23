<?php

declare(strict_types=1);

namespace App\Application\GetConversation\Data;

use Tkotosz\NoThrow\NoThrow;

/** The query: a conversation by its Gmail id. */
final readonly class ConversationQuery
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
