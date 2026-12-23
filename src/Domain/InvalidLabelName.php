<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A name no label can have. */
final readonly class InvalidLabelName implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason)
    {
    }
}
