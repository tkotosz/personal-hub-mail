<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * Gmail no longer has the history from the point asked for (it usually keeps a week, rarely only
 * hours): the mail since the last read is listed instead.
 */
final readonly class HistoryExpired
{
    #[NoThrow]
    public function __construct()
    {
    }
}
