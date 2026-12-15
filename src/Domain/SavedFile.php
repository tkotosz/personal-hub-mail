<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A file written to the hub's files service: its id there and its path. */
final readonly class SavedFile
{
    #[NoThrow]
    public function __construct(public string $id, public string $path)
    {
    }
}
