<?php

declare(strict_types=1);

namespace App\Application\EstimateConversations\Data;

use Tkotosz\NoThrow\NoThrow;

/** The query: what to search for. */
final readonly class EstimateQuery
{
    /**
     * @param string $search in Gmail's search language
     * @param list<string> $labelIds
     */
    #[NoThrow]
    public function __construct(public string $search, public array $labelIds)
    {
    }
}
