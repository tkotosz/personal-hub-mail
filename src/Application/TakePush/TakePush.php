<?php

declare(strict_types=1);

namespace App\Application\TakePush;

use App\Application\TakePush\Component\CheckSender;
use App\Application\TakePush\Component\KeepNotification;
use App\Application\TakePush\Data\PushReceived;
use App\Application\TakePush\Data\Taken;
use App\Application\TakePush\Error\NoNotification;
use App\Application\TakePush\Error\NotFromGmail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case behind the push endpoint: Gmail announced a change of the mailbox. The sender is
 * checked (the hub's push subscription signs every push), the point in the history kept; the
 * worker reads the history after it.
 */
final readonly class TakePush
{
    /** @return Pipeline<PushReceived, Taken, NotFromGmail|NoNotification|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PushReceived::class, 'Take push')
            ->pipe(CheckSender::class)
            ->pipe(KeepNotification::class);
    }
}
