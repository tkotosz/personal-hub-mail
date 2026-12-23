<?php

declare(strict_types=1);

namespace App\Tests\Doubles;

use App\Domain\Address;
use App\Domain\Conversation;
use App\Domain\ConversationBatch;
use App\Domain\ConversationMessage;
use App\Domain\ConversationNotFound;
use App\Domain\Conversations;
use App\Domain\FullConversation;
use App\Domain\Label;
use App\Domain\LabelCount;
use App\Domain\LabelNotFound;
use App\Domain\NotConnected;
use Safe\DateTimeImmutable;

/**
 * Conversations in memory in place of Gmail's. A search finds those whose subject holds its text
 * (Gmail's search language is Gmail's own to know); the newest are the ones that came last.
 */
final class StandInConversations implements Conversations
{
    /** @var array<string, Conversation> by id, the newest last */
    public array $all = [];
    /** @var list<Label> */
    public array $made = [];

    public function __construct(private readonly StandInGmail $gmail)
    {
    }

    /** @param list<string> $labelIds */
    public function arrive(string $id, string $subject, array $labelIds): void
    {
        $this->all[$id] = new Conversation(
            $id,
            new Address('ada@example.org', 'Ada'),
            $subject,
            new DateTimeImmutable('2026-12-15T08:00:00Z'),
            $subject,
            1,
            false,
            $labelIds,
            null,
        );
    }

    public function search(string $search, array $labelIds, array $exclude, int $first): ConversationBatch|NotConnected
    {
        if ($this->gmail->notConnected !== null) {
            return new NotConnected($this->gmail->notConnected);
        }
        $found = array_values(array_filter(
            $this->matching($search, $labelIds),
            static fn (Conversation $c): bool => !in_array($c->id, $exclude, true),
        ));

        return new ConversationBatch(array_slice($found, 0, $first), count($found) > $first);
    }

    public function estimate(string $search, array $labelIds): int|NotConnected
    {
        return $this->gmail->notConnected === null
            ? count($this->matching($search, $labelIds))
            : new NotConnected($this->gmail->notConnected);
    }

    public function conversation(string $id): FullConversation|ConversationNotFound|NotConnected
    {
        if ($this->gmail->notConnected !== null) {
            return new NotConnected($this->gmail->notConnected);
        }
        $found = $this->all[$id] ?? null;

        return $found === null ? new ConversationNotFound($id) : new FullConversation($id, $found->subject, [
            new ConversationMessage(
                "$id-1",
                $found->from,
                [new Address('owner@example.org')],
                [],
                $found->lastMessageAt,
                $found->preview,
                null,
                $found->subject,
                [],
            ),
        ]);
    }

    public function labels(): array|NotConnected
    {
        return $this->gmail->notConnected === null ? $this->made : new NotConnected($this->gmail->notConnected);
    }

    public function count(string $labelId): LabelCount|LabelNotFound|NotConnected
    {
        if ($this->gmail->notConnected !== null) {
            return new NotConnected($this->gmail->notConnected);
        }
        if ($labelId !== 'INBOX' && !array_any($this->made, static fn (Label $l): bool => $l->id === $labelId)) {
            return new LabelNotFound($labelId);
        }

        return new LabelCount(
            count($this->matching('', [$labelId])),
            count($this->matching('', [$labelId, 'UNREAD'])),
        );
    }

    /**
     * @param list<string> $labelIds
     * @return list<Conversation> newest first
     */
    private function matching(string $search, array $labelIds): array
    {
        return array_values(array_filter(
            array_reverse($this->all),
            static fn (Conversation $c): bool => ($search === '' || str_contains($c->subject, $search))
                && array_diff($labelIds, $c->labelIds) === [],
        ));
    }
}
