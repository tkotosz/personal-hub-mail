<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Mail that cannot be sent as given: which input, and why. */
final readonly class InvalidMail implements DomainError
{
    #[NoThrow]
    public function __construct(public string $field, public string $reason)
    {
    }
}
