<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

use function Safe\preg_match;

/**
 * What changes of one conversation, every message of it: labels added and taken away (archiving
 * takes INBOX away, marking read UNREAD), and a move to the trash or out of it. Labels go by Gmail's
 * id. It never deletes: Gmail empties its trash after 30 days.
 */
final readonly class ConversationChange
{
    /** Gmail's own labels that no change sets: the trash has its own switch, the rest are Gmail's */
    private const array GMAILS = ['TRASH', 'SPAM', 'DRAFT', 'SENT', 'CHAT'];
    private const string ID = '/^[A-Za-z0-9_-]{1,64}$/';

    /**
     * @param list<string> $addLabelIds
     * @param list<string> $removeLabelIds
     * @param bool|null $trash true: to the trash once the labels changed; false: out of it first; null: as it is
     */
    #[NoThrow]
    private function __construct(
        public string $conversationId,
        public array $addLabelIds,
        public array $removeLabelIds,
        public ?bool $trash,
    ) {
    }

    /**
     * @param list<string> $addLabelIds
     * @param list<string> $removeLabelIds
     */
    public static function from(
        string $conversationId,
        array $addLabelIds,
        array $removeLabelIds,
        ?bool $trash,
    ): self|InvalidChange {
        if (preg_match(self::ID, $conversationId) !== 1) {
            return new InvalidChange('conversationId', 'No conversation has such an id.');
        }
        foreach (['addLabelIds' => $addLabelIds, 'removeLabelIds' => $removeLabelIds] as $field => $labelIds) {
            foreach ($labelIds as $id) {
                if (preg_match(self::ID, $id) !== 1 || in_array($id, self::GMAILS, true)) {
                    return new InvalidChange($field, "The label \"$id\" cannot be changed here.");
                }
            }
        }
        if (array_intersect($addLabelIds, $removeLabelIds) !== []) {
            return new InvalidChange(null, 'A label is both added and taken away.');
        }
        if ($addLabelIds === [] && $removeLabelIds === [] && $trash === null) {
            return new InvalidChange(null, 'Nothing to change.');
        }

        return new self($conversationId, $addLabelIds, $removeLabelIds, $trash);
    }
}
