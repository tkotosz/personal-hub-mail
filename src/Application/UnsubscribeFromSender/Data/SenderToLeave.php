<?php

declare(strict_types=1);

namespace App\Application\UnsubscribeFromSender\Data;

use Tkotosz\NoThrow\NoThrow;

/** The command: the conversation whose sender is asked to stop. */
final readonly class SenderToLeave
{
    #[NoThrow]
    public function __construct(public string $conversationId)
    {
    }
}
