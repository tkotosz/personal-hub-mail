<?php

declare(strict_types=1);

namespace App\Application\SendMail\Component;

use App\Domain\Gmail;
use App\Domain\NotConnected;
use App\Domain\OutgoingMail;
use App\Domain\SentMail;

/** The mail sent through the owner's Gmail. Gmail being down (or refusing it) throws. */
final readonly class SendIt
{
    public function __construct(private Gmail $gmail)
    {
    }

    public function __invoke(OutgoingMail $mail): SentMail|NotConnected
    {
        return $this->gmail->send($mail);
    }
}
