<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No message of the conversation offers to unsubscribe with one request. */
final readonly class NoOneRequestWayOut implements DomainError
{
    #[NoThrow]
    public function __construct(public string $conversationId)
    {
    }
}
