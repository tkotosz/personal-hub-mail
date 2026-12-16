<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No label with that name in the mailbox; mail never makes one. */
final readonly class LabelNotFound implements DomainError
{
    #[NoThrow]
    public function __construct(public string $name)
    {
    }
}
