<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The message has no attachment with that name. */
final readonly class AttachmentNotFound implements DomainError
{
    #[NoThrow]
    public function __construct(public string $messageId, public string $name)
    {
    }
}
