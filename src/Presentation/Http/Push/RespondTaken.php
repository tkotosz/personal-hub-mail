<?php

declare(strict_types=1);

namespace App\Presentation\Http\Push;

use App\Application\TakePush\Data\Taken;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/** 204: the push is taken (Pub/Sub sends it no more). */
final readonly class RespondTaken
{
    public function __construct(private Respond $respond)
    {
    }

    public function __invoke(Taken $taken): ResponseInterface
    {
        return $this->respond->empty(204);
    }
}
