<?php

declare(strict_types=1);

namespace App\Application\CountLabel\Data;

use Tkotosz\NoThrow\NoThrow;

/** The query: a label by its Gmail id. */
final readonly class LabelQuery
{
    #[NoThrow]
    public function __construct(public string $labelId)
    {
    }
}
