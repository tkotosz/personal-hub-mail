<?php

declare(strict_types=1);

namespace App\Application\ChangeConversations\Data;

use Tkotosz\NoThrow\NoThrow;

/** A change as it was asked for, not checked yet (`ConversationChange` says what it allows). */
final readonly class AskedChange
{
    /**
     * @param list<string> $addLabelIds
     * @param list<string> $removeLabelIds
     */
    #[NoThrow]
    public function __construct(
        public string $conversationId,
        public array $addLabelIds = [],
        public array $removeLabelIds = [],
        public ?bool $trash = null,
    ) {
    }
}
