<?php

declare(strict_types=1);

namespace App\Application\GetMessage\Component;

use App\Application\GetMessage\Data\MessageQuery;
use App\Domain\Gmail;
use App\Domain\MailMessage;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;

/** The message read from Gmail. Gmail being down throws. */
final readonly class FetchMessage
{
    public function __construct(private Gmail $gmail)
    {
    }

    public function __invoke(MessageQuery $query): MailMessage|MessageNotFound|NotConnected
    {
        return $this->gmail->message($query->id);
    }
}
