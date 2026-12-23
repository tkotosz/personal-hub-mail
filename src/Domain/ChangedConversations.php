<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** Conversations changed in Gmail, but for those Gmail refused. */
final readonly class ChangedConversations
{
    /** @param list<string> $failedIds the conversations Gmail refused to change, or that are gone */
    #[NoThrow]
    public function __construct(public array $failedIds)
    {
    }
}
