<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A message of the owner's mailbox, read from Gmail when it is needed; mail keeps no copy of it. */
final readonly class MailMessage
{
    /**
     * @param non-empty-string $id Gmail's message id
     * @param list<Address> $to
     * @param list<string> $labels label names (the system labels' names are their ids: INBOX, …)
     * @param list<AttachmentInfo> $attachments
     * @param string $text the plain-text body (an HTML-only body made plain text)
     */
    #[NoThrow]
    public function __construct(
        public string $id,
        public string $threadId,
        public ?Address $from,
        public array $to,
        public string $subject,
        public DateTimeImmutable $receivedAt,
        public array $labels,
        public array $attachments,
        public string $text,
    ) {
    }

    #[NoThrow]
    public function isNewMail(): bool
    {
        return NewMail::is($this->labels);
    }
}
