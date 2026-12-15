<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** Mail Gmail sent: the message's id in the owner's mailbox (in Sent). */
final readonly class SentMail
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
