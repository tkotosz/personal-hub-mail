<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A conversation in brief, as a card shows it: its latest message stands for all of it. */
final readonly class Conversation
{
    /**
     * @param string $preview the start of the latest message, as Gmail gives it
     * @param list<string> $labelIds the labels of all its messages together, by id
     * @param Unsubscribe|null $unsubscribe the newest way out that one of its messages offers
     */
    #[NoThrow]
    public function __construct(
        public string $id,
        public ?Address $from,
        public string $subject,
        public DateTimeImmutable $lastMessageAt,
        public string $preview,
        public int $messageCount,
        public bool $hasAttachment,
        public array $labelIds,
        public ?Unsubscribe $unsubscribe,
    ) {
    }
}
