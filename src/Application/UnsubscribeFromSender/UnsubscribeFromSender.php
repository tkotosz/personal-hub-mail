<?php

declare(strict_types=1);

namespace App\Application\UnsubscribeFromSender;

use App\Application\UnsubscribeFromSender\Component\AskSender;
use App\Application\UnsubscribeFromSender\Component\FindWayOut;
use App\Application\UnsubscribeFromSender\Data\SenderToLeave;
use App\Domain\ConversationNotFound;
use App\Domain\NoOneRequestWayOut;
use App\Domain\NotConnected;
use App\Domain\SenderAnswer;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case that asks a sender to stop sending, where its mail offers to with one request. A web
 * page or an email to send is the owner's to do.
 */
final readonly class UnsubscribeFromSender
{
    /**
     * @return Pipeline<
     *     SenderToLeave,
     *     SenderAnswer,
     *     NoOneRequestWayOut|ConversationNotFound|NotConnected|BrokenPipe
     * >
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SenderToLeave::class, 'Unsubscribe from sender')
            ->pipe(FindWayOut::class)
            ->pipe(AskSender::class);
    }
}
