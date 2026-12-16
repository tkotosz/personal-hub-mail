<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * A change of a message's labels, by label name: archiving is taking `INBOX` away, marking read
 * taking `UNREAD` away. Something changes; no label is both added and taken away; trash, spam,
 * drafts, sent mail and chats are left to Gmail (mail never deletes and never moves mail out of
 * sight). Names are compared as Gmail does, without regard to case.
 */
final readonly class LabelChange
{
    public const string INBOX = 'INBOX';
    public const string UNREAD = 'UNREAD';
    /** Gmail's most labels added (or taken away) at once */
    public const int MAX_LABELS = 100;
    /** system labels this change does not touch */
    private const array LEFT_TO_GMAIL = ['TRASH', 'SPAM', 'DRAFT', 'SENT', 'CHAT'];

    /**
     * @param list<non-empty-string> $add
     * @param list<non-empty-string> $remove
     */
    #[NoThrow]
    private function __construct(public array $add, public array $remove)
    {
    }

    /**
     * @param bool|null $inbox false: out of the inbox (archived); true: back into it; null: as it is
     * @param bool|null $read true: read; false: unread; null: as it is
     * @param list<string> $add label names to add
     * @param list<string> $remove label names to take away
     */
    #[NoThrow]
    public static function from(?bool $inbox, ?bool $read, array $add, array $remove): self|InvalidChange
    {
        $added = self::names($add, 'addLabels');
        if ($added instanceof InvalidChange) {
            return $added;
        }
        $removed = self::names($remove, 'removeLabels');
        if ($removed instanceof InvalidChange) {
            return $removed;
        }
        if ($inbox === true) {
            $added[] = self::INBOX;
        }
        if ($inbox === false) {
            $removed[] = self::INBOX;
        }
        if ($read === true) {
            $removed[] = self::UNREAD;
        }
        if ($read === false) {
            $added[] = self::UNREAD;
        }
        $added = self::unique($added);
        $removed = self::unique($removed);
        if ($added === [] && $removed === []) {
            return new InvalidChange(null, 'Nothing to change: give inbox, read, addLabels or removeLabels.');
        }
        $both = array_intersect(array_map(strtolower(...), $added), array_map(strtolower(...), $removed));
        if ($both !== []) {
            return new InvalidChange(
                null,
                'A label cannot be added and taken away at once: ' . implode(', ', $both) . '.',
            );
        }

        return new self($added, $removed);
    }

    /**
     * The names given, trimmed; refused when one is empty or left to Gmail, or when there are too many.
     *
     * @param list<string> $names
     * @return list<non-empty-string>|InvalidChange
     */
    #[NoThrow]
    private static function names(array $names, string $field): array|InvalidChange
    {
        if (count($names) > self::MAX_LABELS) {
            return new InvalidChange($field, 'At most ' . self::MAX_LABELS . ' labels at once.');
        }
        $valid = [];
        foreach ($names as $name) {
            $name = trim($name);
            if ($name === '') {
                return new InvalidChange($field, 'A label name is not empty.');
            }
            if (in_array(strtoupper($name), self::LEFT_TO_GMAIL, true)) {
                return new InvalidChange(
                    $field,
                    "$name is left to Gmail: mail does not trash, report spam or change drafts, sent mail or chats.",
                );
            }
            $valid[] = $name;
        }

        return $valid;
    }

    /**
     * Each name once (the first spelling kept).
     *
     * @param list<non-empty-string> $names
     * @return list<non-empty-string>
     */
    #[NoThrow]
    private static function unique(array $names): array
    {
        $unique = [];
        foreach ($names as $name) {
            $unique[strtolower($name)] ??= $name;
        }

        return array_values($unique);
    }
}
