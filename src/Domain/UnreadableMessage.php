<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/**
 * Gmail answered for the message, but its answer could not be read (a part not as documented):
 * the message is skipped, not the mail after it.
 */
final readonly class UnreadableMessage implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
