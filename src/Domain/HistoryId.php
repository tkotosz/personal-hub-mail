<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * A point in the mailbox's history, as Gmail numbers it: a push names the newest, a history read
 * starts after one. Gmail's history ids are unsigned 64-bit numbers, kept as their digits.
 */
final readonly class HistoryId
{
    /** @param non-empty-string $digits */
    #[NoThrow]
    private function __construct(private string $digits)
    {
    }

    /** The history id, or null when the text is no unsigned number of at most 20 digits. */
    #[NoThrow]
    public static function from(string $text): ?self
    {
        if (!ctype_digit($text)) {
            return null;
        }
        $digits = ltrim($text, '0');
        $digits = $digits === '' ? '0' : $digits;

        return strlen($digits) <= 20 ? new self($digits) : null;
    }

    /** Whether this point comes after the other one. */
    #[NoThrow]
    public function isAfter(self $other): bool
    {
        return strlen($this->digits) !== strlen($other->digits)
            ? strlen($this->digits) > strlen($other->digits)
            : strcmp($this->digits, $other->digits) > 0;
    }

    /** @return non-empty-string */
    #[NoThrow]
    public function asString(): string
    {
        return $this->digits;
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->digits === $other->digits;
    }
}
