<?php

declare(strict_types=1);

namespace App\Application\GetMessage;

use App\Application\GetMessage\Component\FetchMessage;
use App\Application\GetMessage\Data\MessageQuery;
use App\Domain\MailMessage;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;
use App\Domain\UnreadableMessage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that reads one message from Gmail: its headers, plain-text body and attachments' list. */
final readonly class GetMessage
{
    /** @return Pipeline<MessageQuery, MailMessage, MessageNotFound|UnreadableMessage|NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MessageQuery::class, 'Get message')
            ->pipe(FetchMessage::class);
    }
}
