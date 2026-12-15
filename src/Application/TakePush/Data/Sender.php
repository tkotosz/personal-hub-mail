<?php

declare(strict_types=1);

namespace App\Application\TakePush\Data;

use Tkotosz\NoThrow\NoThrow;

/** A push whose sender was checked: the history id it names. */
final readonly class Sender
{
    #[NoThrow]
    public function __construct(public ?string $historyId)
    {
    }
}
