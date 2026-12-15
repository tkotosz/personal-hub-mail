<?php

declare(strict_types=1);

namespace App\Application\ForgetAnnounced\Data;

use Tkotosz\NoThrow\NoThrow;

/** The command: the daily purge is due. */
final readonly class PurgeRound
{
    #[NoThrow]
    public function __construct()
    {
    }
}
