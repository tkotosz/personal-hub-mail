<?php

declare(strict_types=1);

namespace App\Application\WatchMailbox\Data;

use Tkotosz\NoThrow\NoThrow;

/** The command: start or renew the watch; with `onlyWhenDue`, only when it is due (Mailbox::watchDue()). */
final readonly class WatchRequest
{
    #[NoThrow]
    public function __construct(public bool $onlyWhenDue)
    {
    }
}
