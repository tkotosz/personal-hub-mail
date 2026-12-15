<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\ReadModel;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A message announced: its Gmail id, when it was received and when it was announced. */
final readonly class AnnouncedMessage
{
    #[NoThrow]
    public function __construct(
        public string $id,
        public DateTimeImmutable $receivedAt,
        public DateTimeImmutable $announcedAt,
    ) {
    }
}
