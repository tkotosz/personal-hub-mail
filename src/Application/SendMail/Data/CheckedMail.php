<?php

declare(strict_types=1);

namespace App\Application\SendMail\Data;

use App\Domain\EmailAddress;
use Tkotosz\NoThrow\NoThrow;

/** Mail whose recipients, subject and text were checked; its attachments still paths. */
final readonly class CheckedMail
{
    /**
     * @param non-empty-list<EmailAddress> $to
     * @param list<string> $attachments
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
