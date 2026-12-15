<?php

declare(strict_types=1);

namespace App\Application\TakePush\Data;

use Tkotosz\NoThrow\NoThrow;

/** The command: a push as it came, its Authorization header and the history id it names (null: none). */
final readonly class PushReceived
{
    #[NoThrow]
    public function __construct(public string $authorization, public ?string $historyId)
    {
    }
}
