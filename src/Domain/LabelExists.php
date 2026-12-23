<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The owner already has a label with that name. */
final readonly class LabelExists implements DomainError
{
    #[NoThrow]
    public function __construct(public string $name)
    {
    }
}
