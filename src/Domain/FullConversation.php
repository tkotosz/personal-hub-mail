<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A conversation with its messages in full, newest first. */
final readonly class FullConversation
{
    /**
     * @param list<ConversationMessage> $messages
     */
    #[NoThrow]
    public function __construct(
        public string $id,
        public string $subject,
        public array $messages,
    ) {
    }
}
