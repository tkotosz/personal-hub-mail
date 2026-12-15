<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/**
 * mail has no Gmail to use: the owner has not connected Gmail or granted it to mail
 * (`not_granted`, `not_connected`, `client_missing`), the connection fails (`failing`: the owner
 * reconnects), or Gmail's push is not set up on this server (`not_configured`).
 */
final readonly class NotConnected implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason)
    {
    }
}
