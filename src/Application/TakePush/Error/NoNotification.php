<?php

declare(strict_types=1);

namespace App\Application\TakePush\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A signed push that names no point in the history: nothing to keep. */
final readonly class NoNotification implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
