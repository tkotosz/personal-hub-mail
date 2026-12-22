<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Announcements;
use App\Domain\LabelChange;
use App\Domain\SentMail;
use App\Domain\UpdatedMessage;
use App\Infrastructure\MessageChanged;

/** What the hub is told, in memory: for the application tests (`made`: each event's type and data, in order). */
final class InMemoryAnnouncements implements Announcements
{
    /** @var list<array{string, array<string, mixed>}> */
    public array $made = [];

    public function changed(UpdatedMessage $message, LabelChange $change): void
    {
        foreach (MessageChanged::events($message->id, $change) as $type => $data) {
            $this->made[] = [$type, $data];
        }
    }

    public function sent(SentMail $mail): void
    {
        $this->made[] = ['mail.message.sent', ['id' => $mail->id]];
    }
}
