<?php

declare(strict_types=1);

namespace App\Application\ChangeConversations\Data;

use App\Domain\ConversationChange;
use Tkotosz\NoThrow\NoThrow;

/** The changes, every one of them allowed. */
final readonly class CheckedChanges
{
    /** @param list<ConversationChange> $changes */
    #[NoThrow]
    public function __construct(public array $changes)
    {
    }
}
