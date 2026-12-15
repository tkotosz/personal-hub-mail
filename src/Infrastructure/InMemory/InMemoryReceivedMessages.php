<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ShowStatus\ReadModel\AnnouncedMessage;
use App\Application\ShowStatus\ReadModel\RecentMessages;
use App\Domain\MailMessage;
use App\Domain\ReceivedMessages;
use App\Infrastructure\MessageReceived;
use DateTimeImmutable;

/**
 * The messages announced, in memory: for the application tests. The events a real store records
 * are listed (`announced`), with their data.
 */
final class InMemoryReceivedMessages implements ReceivedMessages, RecentMessages
{
    /** @var array<string, AnnouncedMessage> by id, in the order announced */
    private array $messages = [];
    /** @var list<array<string, mixed>> the data of each `mail.message.received` the real store would record */
    public array $announced = [];

    public function has(string $id): bool
    {
        return isset($this->messages[$id]);
    }

    public function announce(MailMessage $message, DateTimeImmutable $at): bool
    {
        if (isset($this->messages[$message->id])) {
            return false;
        }
        $this->messages[$message->id] = new AnnouncedMessage($message->id, $message->receivedAt, $at);
        $this->announced[] = MessageReceived::data($message);

        return true;
    }

    public function forgetBefore(DateTimeImmutable $before): int
    {
        $kept = array_filter($this->messages, static fn (AnnouncedMessage $m): bool => $m->announcedAt >= $before);
        $forgotten = count($this->messages) - count($kept);
        $this->messages = $kept;

        return $forgotten;
    }

    public function recent(int $count): array
    {
        $newestFirst = array_values($this->messages);
        usort(
            $newestFirst,
            static fn (AnnouncedMessage $a, AnnouncedMessage $b): int
                => [$b->announcedAt, $b->receivedAt] <=> [$a->announcedAt, $a->receivedAt],
        );

        return array_slice($newestFirst, 0, $count);
    }
}
