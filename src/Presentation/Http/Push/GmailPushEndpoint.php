<?php

declare(strict_types=1);

namespace App\Presentation\Http\Push;

use App\Application\TakePush\TakePush;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * POST /hooks/gmail: Gmail's push, through Google Pub/Sub, on the public API address (mail's own
 * route, compose.yaml). 204 at once when the push is the hub subscription's (the worker reads the
 * history); 401 when it is not. A store that is down is a 500, and Pub/Sub sends the push again.
 */
final readonly class GmailPushEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Gmail push endpoint')
            ->pipe(Route::post('/hooks/gmail'))
            ->pipe(ReadPush::class)
            ->pipe(TakePush::class)
            ->pipe(RespondTaken::class)
            ->pipeError(AnswerNotFromGmail::class)
            ->pipeError(AnswerNoNotification::class);
    }
}
