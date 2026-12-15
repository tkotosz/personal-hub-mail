<?php

declare(strict_types=1);

namespace App\Application\SendMail\Data;

use Tkotosz\NoThrow\NoThrow;

/** The command: mail as asked for: recipients, subject, plain text, paths of files to attach. */
final readonly class MailToSend
{
    /**
     * @param list<string> $to
     * @param list<string> $attachments
     */
    #[NoThrow]
    public function __construct(
        public array $to,
        public string $subject,
        public string $text,
        public array $attachments = [],
    ) {
    }
}
