<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** How many conversations have a label, and how many of those have an unread message. */
final readonly class LabelCount
{
    #[NoThrow]
    public function __construct(public int $conversations, public int $unread)
    {
    }
}
