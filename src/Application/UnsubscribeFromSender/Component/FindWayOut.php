<?php

declare(strict_types=1);

namespace App\Application\UnsubscribeFromSender\Component;

use App\Application\UnsubscribeFromSender\Data\SenderToLeave;
use App\Domain\ConversationNotFound;
use App\Domain\Conversations;
use App\Domain\NoOneRequestWayOut;
use App\Domain\NotConnected;
use App\Domain\Unsubscribe;
use App\Domain\UnsubscribeWay;

/**
 * The address to ask, read from the mail itself now, so that nobody can have the hub send a request
 * to an address of their choice. Gmail being down throws.
 */
final readonly class FindWayOut
{
    public function __construct(private Conversations $conversations)
    {
    }

    public function __invoke(
        SenderToLeave $sender,
    ): Unsubscribe|NoOneRequestWayOut|ConversationNotFound|NotConnected {
        $found = $this->conversations->wayOut($sender->conversationId);

        return $found === null || ($found instanceof Unsubscribe && $found->way !== UnsubscribeWay::OneClick)
            ? new NoOneRequestWayOut($sender->conversationId)
            : $found;
    }
}
