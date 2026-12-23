<?php

declare(strict_types=1);

namespace App\Application\UnsubscribeFromSender\Component;

use App\Domain\SenderAnswer;
use App\Domain\Senders;
use App\Domain\Unsubscribe;

/** The sender asked to stop, and what it said. */
final readonly class AskSender
{
    public function __construct(private Senders $senders)
    {
    }

    public function __invoke(Unsubscribe $unsubscribe): SenderAnswer
    {
        return $this->senders->askToStop($unsubscribe);
    }
}
