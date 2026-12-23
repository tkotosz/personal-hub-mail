<?php

declare(strict_types=1);

namespace App\Application\ChangeConversations\Data;

use Tkotosz\NoThrow\NoThrow;

/** The command: the changes asked for, one per conversation. */
final readonly class ConversationsToChange
{
    /** @param list<AskedChange> $changes */
    #[NoThrow]
    public function __construct(public array $changes)
    {
    }
}
