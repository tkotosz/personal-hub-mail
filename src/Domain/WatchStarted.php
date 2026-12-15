<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A watch Gmail started: where the mailbox's history was, and when the watch ends. */
final readonly class WatchStarted
{
    #[NoThrow]
    public function __construct(public HistoryId $historyId, public DateTimeImmutable $expiresAt)
    {
    }
}
