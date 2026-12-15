<?php

declare(strict_types=1);

namespace App\Application\WatchMailbox\Data;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** The watch's expiry when it was started or renewed now; null when it was not due. */
final readonly class Watched
{
    #[NoThrow]
    public function __construct(public ?DateTimeImmutable $expiresAt)
    {
    }
}
