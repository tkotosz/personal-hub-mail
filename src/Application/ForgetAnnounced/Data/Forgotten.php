<?php

declare(strict_types=1);

namespace App\Application\ForgetAnnounced\Data;

use Tkotosz\NoThrow\NoThrow;

/** How many message ids were forgotten. */
final readonly class Forgotten
{
    #[NoThrow]
    public function __construct(public int $count)
    {
    }
}
