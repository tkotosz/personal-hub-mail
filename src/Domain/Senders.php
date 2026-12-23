<?php

declare(strict_types=1);

namespace App\Domain;

/** The servers of those who send the owner mail. */
interface Senders
{
    /** Asks a sender to stop sending, with the one request its mail offers (RFC 8058). */
    public function askToStop(Unsubscribe $unsubscribe): SenderAnswer;
}
