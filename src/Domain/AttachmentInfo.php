<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** An attachment of a message, without its bytes: its file name, media type and size in bytes. */
final readonly class AttachmentInfo
{
    #[NoThrow]
    public function __construct(public string $name, public string $mimeType, public int $size)
    {
    }
}
