<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * The conversations of the owner's Gmail (Gmail's threads), for sorting them: read when asked for,
 * through the connection granted to mail; mail keeps no copy. Without a connection every call gives
 * NotConnected; Gmail being down throws.
 */
interface Conversations
{
    /**
     * The newest conversations that match and are not among the excluded.
     *
     * @param string $search in Gmail's search language; '' matches everything outside spam and trash
     * @param list<string> $labelIds labels each conversation must have, by id
     * @param list<string> $exclude conversation ids to leave out
     * @param positive-int $first
     * @throws RuntimeException Gmail is down
     */
    public function search(string $search, array $labelIds, array $exclude, int $first): ConversationBatch|NotConnected;

    /**
     * How many conversations match, as Gmail estimates it.
     *
     * @param list<string> $labelIds
     * @throws RuntimeException Gmail is down
     */
    public function estimate(string $search, array $labelIds): int|NotConnected;

    /**
     * A conversation with every message in full.
     *
     * @throws RuntimeException Gmail is down
     */
    public function conversation(string $id): FullConversation|ConversationNotFound|NotConnected;

    /**
     * The labels the owner made, by name.
     *
     * @return list<Label>|NotConnected
     * @throws RuntimeException Gmail is down
     */
    public function labels(): array|NotConnected;

    /**
     * How many conversations have the label (one of Gmail's own too, such as INBOX), exactly.
     *
     * @throws RuntimeException Gmail is down
     */
    public function count(string $labelId): LabelCount|LabelNotFound|NotConnected;

    /**
     * Changes conversations, each on its own: one Gmail refuses does not stop the others. A change
     * into the state a conversation is already in succeeds.
     *
     * @param list<ConversationChange> $changes
     * @throws RuntimeException Gmail is down
     */
    public function change(array $changes): ChangedConversations|NotConnected;

    /** @throws RuntimeException Gmail is down */
    public function makeLabel(LabelName $name): Label|LabelExists|NotConnected;

    /**
     * The newest way to unsubscribe that a message of the conversation offers; null when none does.
     *
     * @throws RuntimeException Gmail is down
     */
    public function wayOut(string $id): Unsubscribe|ConversationNotFound|NotConnected|null;
}
