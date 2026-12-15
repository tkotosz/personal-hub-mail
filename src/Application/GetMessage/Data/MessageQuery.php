<?php

declare(strict_types=1);

namespace App\Application\GetMessage\Data;

use Tkotosz\NoThrow\NoThrow;

/** The query: a message by its Gmail id. */
final readonly class MessageQuery
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
