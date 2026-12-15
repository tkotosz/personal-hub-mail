<?php

declare(strict_types=1);

namespace App\Application\TakePush\Data;

use App\Domain\HistoryId;
use Tkotosz\NoThrow\NoThrow;

/** The push taken: the point in the history it named. */
final readonly class Taken
{
    #[NoThrow]
    public function __construct(public HistoryId $historyId)
    {
    }
}
