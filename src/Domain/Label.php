<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A label the owner made. */
final readonly class Label
{
    #[NoThrow]
    public function __construct(public string $id, public string $name)
    {
    }
}
