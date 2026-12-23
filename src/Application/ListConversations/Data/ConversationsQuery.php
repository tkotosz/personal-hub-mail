<?php

declare(strict_types=1);

namespace App\Application\ListConversations\Data;

use Tkotosz\NoThrow\NoThrow;

/** The query: what to search for, the conversations already seen, and how many to give. */
final readonly class ConversationsQuery
{
    /**
     * @param string $search in Gmail's search language
     * @param list<string> $labelIds
     * @param list<string> $exclude conversation ids
     */
    #[NoThrow]
    public function __construct(
        public string $search,
        public array $labelIds,
        public array $exclude,
        public int $first,
    ) {
    }
}
