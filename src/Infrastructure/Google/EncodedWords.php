<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use function Safe\preg_replace_callback;

/**
 * A header's text with its encoded words (RFC 2047, `=?UTF-8?B?w4Fkw6Ft?=`) decoded and the rest
 * kept as it is. Senders also put plain UTF-8 in headers, which Gmail passes on unchanged;
 * `mb_decode_mimeheader()` on the whole text would turn each of its accented letters into `?`.
 */
final readonly class EncodedWords
{
    /** One encoded word, or several separated only by white space (which goes, RFC 2047 6.2). */
    private const string WORDS = '/=\?[^?\s]+\?[BbQq]\?[^?\s]*\?=(?:\s+=\?[^?\s]+\?[BbQq]\?[^?\s]*\?=)*/';

    public static function decode(string $text): string
    {
        return preg_replace_callback(
            self::WORDS,
            // The match is ASCII only, the one input mb_decode_mimeheader() reads correctly.
            static fn (array $words): string => is_string($words[0]) ? mb_decode_mimeheader($words[0]) : '',
            $text,
        );
    }
}
