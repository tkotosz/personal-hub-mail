<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\Data;

use App\Application\ShowStatus\ReadModel\AnnouncedMessage;
use App\Domain\Mailbox;
use Tkotosz\NoThrow\NoThrow;

/** The mailbox's state and the messages announced last, newest first. */
final readonly class MailStatus
{
    /** @param list<AnnouncedMessage> $recent */
    #[NoThrow]
    public function __construct(public Mailbox $mailbox, public array $recent)
    {
    }
}
