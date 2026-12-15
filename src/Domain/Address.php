<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** An address on a message as Gmail gives it: the address and the name shown with it, if any. */
final readonly class Address
{
    #[NoThrow]
    public function __construct(public string $address, public ?string $name = null)
    {
    }
}
