<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\Data;

use Tkotosz\NoThrow\NoThrow;

/** The query: the status, with up to `recent` of the messages announced last. */
final readonly class StatusQuery
{
    /** @param int<0, 50> $recent */
    #[NoThrow]
    public function __construct(public int $recent)
    {
    }
}
