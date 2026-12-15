<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** Mail to send: checked recipients, subject and plain text, and the files attached. */
final readonly class OutgoingMail
{
    /**
     * @param non-empty-list<EmailAddress> $to
     * @param list<FileContent> $attachments
     */
    #[NoThrow]
    public function __construct(
        public array $to,
        public string $subject,
        public string $text,
        public array $attachments,
    ) {
    }
}
