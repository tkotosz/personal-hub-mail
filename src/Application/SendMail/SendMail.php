<?php

declare(strict_types=1);

namespace App\Application\SendMail;

use App\Application\SendMail\Component\CheckMail;
use App\Application\SendMail\Component\GatherAttachments;
use App\Application\SendMail\Component\SendIt;
use App\Application\SendMail\Data\MailToSend;
use App\Domain\FileNotFound;
use App\Domain\InvalidMail;
use App\Domain\NotConnected;
use App\Domain\SentMail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case that sends mail from the owner's Gmail to other people: the mail checked, the files
 * attached read from the hub's files, the message sent (it shows in the owner's Sent mail).
 */
final readonly class SendMail
{
    /** @return Pipeline<MailToSend, SentMail, InvalidMail|FileNotFound|NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MailToSend::class, 'Send mail')
            ->pipe(CheckMail::class)
            ->pipe(GatherAttachments::class)
            ->pipe(SendIt::class);
    }
}
