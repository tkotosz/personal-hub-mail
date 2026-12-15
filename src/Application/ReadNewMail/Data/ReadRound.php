<?php

declare(strict_types=1);

namespace App\Application\ReadNewMail\Data;

use Tkotosz\NoThrow\NoThrow;

/** The command: a worker round asks whether there is mail to read. */
final readonly class ReadRound
{
    #[NoThrow]
    public function __construct()
    {
    }
}
