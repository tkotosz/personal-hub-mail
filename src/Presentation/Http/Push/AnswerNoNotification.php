<?php

declare(strict_types=1);

namespace App\Presentation\Http\Push;

use App\Application\TakePush\Error\NoNotification;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Turnout\Http\Respond;

/**
 * 204 for a signed push that names no history id: sending it again would change nothing, so
 * Pub/Sub is told it is taken; the log says so.
 */
final readonly class AnswerNoNotification
{
    public function __construct(private Respond $respond, private LoggerInterface $logger)
    {
    }

    public function __invoke(NoNotification $error): ResponseInterface
    {
        $this->logger->warning('A Gmail push without a history id: dropped');

        return $this->respond->empty(204);
    }
}
