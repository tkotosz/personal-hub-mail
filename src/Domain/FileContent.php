<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A file of the hub's files service, read: its name, media type and bytes. */
final readonly class FileContent
{
    #[NoThrow]
    public function __construct(public string $name, public string $mediaType, public string $bytes)
    {
    }
}
