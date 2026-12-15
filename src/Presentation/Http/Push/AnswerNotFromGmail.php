<?php

declare(strict_types=1);

namespace App\Presentation\Http\Push;

use App\Application\TakePush\Error\NotFromGmail;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 401: not signed by the hub's push subscription. */
final readonly class AnswerNotFromGmail
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(NotFromGmail $error): ResponseInterface
    {
        return $this->respond->empty(401);
    }
}
