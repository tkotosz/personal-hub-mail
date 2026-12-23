<?php

declare(strict_types=1);

namespace App\Tests\Doubles;

use App\Domain\Address;
use App\Domain\ChangedConversations;
use App\Domain\Conversation;
use App\Domain\ConversationBatch;
use App\Domain\ConversationMessage;
use App\Domain\ConversationNotFound;
use App\Domain\Conversations;
use App\Domain\FullConversation;
use App\Domain\Label;
use App\Domain\LabelCount;
use App\Domain\LabelExists;
use App\Domain\LabelName;
use App\Domain\LabelNotFound;
use App\Domain\NotConnected;
use App\Domain\Unsubscribe;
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
    /** @var list<string> conversations Gmail refuses to change */
    public array $refused = [];
    /** @var list<string> conversations in the trash */
    public array $trash = [];

    public function __construct(private readonly StandInGmail $gmail)
    {
    }

    /** @param list<string> $labelIds */
    public function arrive(string $id, string $subject, array $labelIds, ?Unsubscribe $unsubscribe = null): void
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
            $unsubscribe,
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

    public function change(array $changes): ChangedConversations|NotConnected
    {
        if ($this->gmail->notConnected !== null) {
            return new NotConnected($this->gmail->notConnected);
        }
        $failed = [];
        foreach ($changes as $change) {
            $id = $change->conversationId;
            $found = $this->all[$id] ?? null;
            if ($found === null || in_array($id, $this->refused, true)) {
                $failed[] = $id;
                continue;
            }
            $labels = array_values(array_unique([
                ...array_diff($found->labelIds, $change->removeLabelIds),
                ...$change->addLabelIds,
            ]));
            $this->arrive($id, $found->subject, $labels, $found->unsubscribe);
            $this->trash = match ($change->trash) {
                null => $this->trash,
                true => [...$this->trash, $id],
                false => array_values(array_diff($this->trash, [$id])),
            };
        }

        return new ChangedConversations($failed);
    }

    public function makeLabel(LabelName $name): Label|LabelExists|NotConnected
    {
        if ($this->gmail->notConnected !== null) {
            return new NotConnected($this->gmail->notConnected);
        }
        if (in_array($name->asString(), array_column($this->made, 'name'), true)) {
            return new LabelExists($name->asString());
        }

        return $this->made[] = new Label('Label_' . count($this->made), $name->asString());
    }

    public function wayOut(string $id): Unsubscribe|ConversationNotFound|NotConnected|null
    {
        if ($this->gmail->notConnected !== null) {
            return new NotConnected($this->gmail->notConnected);
        }

        return isset($this->all[$id]) ? $this->all[$id]->unsubscribe : new ConversationNotFound($id);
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
