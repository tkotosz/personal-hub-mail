<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** The messages added since a point in the history, oldest first, and the newest point read. */
final readonly class HistoryChanges
{
    /** @param list<AddedMessage> $added */
    #[NoThrow]
    public function __construct(public array $added, public HistoryId $newest)
    {
    }
}
