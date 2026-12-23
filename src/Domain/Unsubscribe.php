<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** How a sender lets the reader unsubscribe: the way, and its address. */
final readonly class Unsubscribe
{
    #[NoThrow]
    public function __construct(public UnsubscribeWay $way, public string $address)
    {
    }
}
