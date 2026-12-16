<?php

declare(strict_types=1);

namespace App\Application\UpdateMessage\Data;

use Tkotosz\NoThrow\NoThrow;

/**
 * The command: what to change of a message, by the message's Gmail id; each part optional (null or
 * empty: as it is).
 */
final readonly class MessageUpdate
{
    /**
     * @param bool|null $inbox false archives the message, true moves it back to the inbox
     * @param bool|null $read true marks it read, false unread
     * @param list<string> $addLabels label names
     * @param list<string> $removeLabels label names
     */
    #[NoThrow]
    public function __construct(
        public string $messageId,
        public ?bool $inbox = null,
        public ?bool $read = null,
        public array $addLabels = [],
        public array $removeLabels = [],
    ) {
    }
}
