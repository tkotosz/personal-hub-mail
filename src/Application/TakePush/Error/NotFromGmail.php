<?php

declare(strict_types=1);

namespace App\Application\TakePush\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A request to the push address that the hub's push subscription did not sign. */
final readonly class NotFromGmail implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
