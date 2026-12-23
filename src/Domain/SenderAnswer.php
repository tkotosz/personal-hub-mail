<?php

declare(strict_types=1);

namespace App\Domain;

/** What a sender's server said to a request to stop sending. */
enum SenderAnswer: string
{
    case Accepted = 'ACCEPTED';
    case Refused = 'REFUSED';
    /** it could not be reached, or did not answer in time */
    case Unreachable = 'UNREACHABLE';
}
