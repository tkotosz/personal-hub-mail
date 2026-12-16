<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A change of a message's labels that cannot be made as given: which input (null: the change as a whole), and why. */
final readonly class InvalidChange implements DomainError
{
    #[NoThrow]
    public function __construct(public ?string $field, public string $reason)
    {
    }
}
