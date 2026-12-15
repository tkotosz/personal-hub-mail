<?php

declare(strict_types=1);

namespace App\Application\TakePush\Component;

use App\Application\TakePush\Data\PushReceived;
use App\Application\TakePush\Data\Sender;
use App\Application\TakePush\Error\NotFromGmail;
use App\Domain\PushSender;

/** The push's sender checked: the hub's Gmail push subscription, or the push is refused. */
final readonly class CheckSender
{
    public function __construct(private PushSender $sender)
    {
    }

    public function __invoke(PushReceived $push): Sender|NotFromGmail
    {
        return $this->sender->isGmailPush($push->authorization) ? new Sender($push->historyId) : new NotFromGmail();
    }
}
