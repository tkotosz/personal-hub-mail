<?php

declare(strict_types=1);

namespace App\Application\ReadNewMail;

use App\Application\ReadNewMail\Component\ReadChanges;
use App\Application\ReadNewMail\Data\MailRead;
use App\Application\ReadNewMail\Data\ReadRound;
use App\Domain\NotConnected;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case the worker runs every round: when Gmail announced a newer point (or a renewal asks
 * for a read), the history since the last read is read and every new message announced once
 * (`mail.message.received`). Where Gmail no longer has that history, the mail since the last read
 * is listed instead: nothing is lost, only late.
 */
final readonly class ReadNewMail
{
    /** @return Pipeline<ReadRound, MailRead, NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReadRound::class, 'Read new mail')
            ->pipe(ReadChanges::class);
    }
}
