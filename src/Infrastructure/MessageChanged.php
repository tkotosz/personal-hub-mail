<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\LabelChange;

/**
 * The events a change of a message's labels makes: `mail.message.archived` when it left the inbox,
 * `mail.message.labeled` when other labels were added or taken away. Each holds the message's id;
 * the second the labels' names too. Reading a message, marking it unread and moving it back to the
 * inbox make none.
 */
final readonly class MessageChanged
{
    public const string ARCHIVED = 'mail.message.archived';
    public const string LABELED = 'mail.message.labeled';

    /** @return array<string, array<string, mixed>> the data by the event's type */
    public static function events(string $messageId, LabelChange $change): array
    {
        $events = [];
        if (in_array(LabelChange::INBOX, array_map(strtoupper(...), $change->remove), true)) {
            $events[self::ARCHIVED] = ['id' => $messageId];
        }
        $added = self::labels($change->add);
        $removed = self::labels($change->remove);
        if ($added !== [] || $removed !== []) {
            $events[self::LABELED] = ['id' => $messageId, 'added' => $added, 'removed' => $removed];
        }

        return $events;
    }

    /**
     * The names that are labels to the owner: not the inbox, not whether the message was read.
     *
     * @param list<string> $names
     * @return list<string>
     */
    private static function labels(array $names): array
    {
        return array_values(array_filter(
            $names,
            static fn (string $name): bool
                => !in_array(strtoupper($name), [LabelChange::INBOX, LabelChange::UNREAD], true),
        ));
    }
}
