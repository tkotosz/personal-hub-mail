<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** One message of a conversation, in full. */
final readonly class ConversationMessage
{
    /**
     * @param list<Address> $to
     * @param list<Address> $cc
     * @param string|null $html the HTML body, as it was sent: never show it outside a sandbox
     * @param string|null $text the plain-text body, where there is no HTML one
     * @param list<AttachmentInfo> $attachments
     */
    #[NoThrow]
    public function __construct(
        public string $id,
        public ?Address $from,
        public array $to,
        public array $cc,
        public DateTimeImmutable $sentAt,
        public string $preview,
        public ?string $html,
        public ?string $text,
        public array $attachments,
    ) {
    }
}
