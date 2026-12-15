<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** An attachment's bytes, with its name and media type, and when its message was received. */
final readonly class AttachmentContent
{
    #[NoThrow]
    public function __construct(
        public string $name,
        public string $mimeType,
        public string $bytes,
        public DateTimeImmutable $receivedAt,
    ) {
    }
}
