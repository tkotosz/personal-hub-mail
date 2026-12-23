<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use App\Domain\AttachmentInfo;
use App\Domain\MailMessage;
use DateTimeImmutable as Time;
use RuntimeException;
use Safe\DateTimeImmutable;
use Safe\Exceptions\PcreException;

use function Safe\mb_convert_encoding;
use function Safe\preg_match;
use function Safe\preg_replace;

/**
 * A message as Gmail's API gives it (`format=full`) read into a MailMessage: the headers, the
 * labels by name, the attachments (parts with a file name) and the plain-text body (the first
 * text/plain part, or the first text/html part made plain). Gmail's answer is outside data: what is
 * not as documented throws.
 */
final readonly class GmailMessage
{
    /**
     * @param array<array-key, mixed> $message
     * @param array<string, string> $labelNames label id → name
     */
    public static function read(array $message, array $labelNames): MailMessage
    {
        $id = Json::string($message, 'id');
        if ($id === '') {
            throw new RuntimeException('A Gmail message without an id');
        }
        $payload = Json::object($message, 'payload');
        $headers = self::headers($payload);
        $labels = array_map(
            static fn (string $label): string => $labelNames[$label] ?? $label,
            Json::strings($message, 'labelIds'),
        );
        $from = AddressList::parse($headers['from'] ?? '');

        return new MailMessage(
            $id,
            Json::string($message, 'threadId'),
            $from[0] ?? null,
            AddressList::parse($headers['to'] ?? ''),
            trim(EncodedWords::decode($headers['subject'] ?? '')),
            self::receivedAt($message),
            $labels,
            self::attachments($payload),
            self::text($payload),
        );
    }

    /** @param array<array-key, mixed> $message */
    public static function receivedAt(array $message): Time
    {
        $milliseconds = Json::string($message, 'internalDate');
        if (preg_match('/^[0-9]{1,16}$/', $milliseconds) !== 1) {
            throw new RuntimeException('A Gmail message without its time');
        }

        return new DateTimeImmutable('@' . intdiv((int) $milliseconds, 1000));
    }

    /**
     * The first part (depth first) that is an attachment with the name given.
     *
     * @param array<array-key, mixed> $payload
     * @return array<array-key, mixed>|null
     */
    public static function attachmentPart(array $payload, string $name): ?array
    {
        foreach (self::parts($payload) as $part) {
            if (Json::string($part, 'filename') === $name && $name !== '') {
                return $part;
            }
        }

        return null;
    }

    /** Gmail's base64url body data decoded. */
    public static function decode(string $data): string
    {
        // false is an answer here (no base64url), not a failure: PHP's own function
        $bytes = base64_decode(strtr($data, '-_', '+/'), true); // @phpstan-ignore theCodingMachineSafe.function
        if ($bytes === false) {
            throw new RuntimeException('Gmail body data that is not base64url');
        }

        return $bytes;
    }

    /**
     * Every part of the message, depth first, the payload itself first.
     *
     * @param array<array-key, mixed> $part
     * @return list<array<array-key, mixed>>
     */
    private static function parts(array $part): array
    {
        $all = [$part];
        foreach (Json::objects($part, 'parts') as $child) {
            $all = [...$all, ...self::parts($child)];
        }

        return $all;
    }

    /**
     * The part's headers by lower-case name (the first of each).
     *
     * @param array<array-key, mixed> $part
     * @return array<string, string>
     */
    public static function headers(array $part): array
    {
        $headers = [];
        foreach (Json::objects($part, 'headers') as $header) {
            $name = strtolower(Json::string($header, 'name'));
            $headers[$name] ??= Json::string($header, 'value');
        }

        return $headers;
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return list<AttachmentInfo>
     */
    public static function attachments(array $payload): array
    {
        $attachments = [];
        foreach (self::parts($payload) as $part) {
            $name = Json::string($part, 'filename');
            if ($name !== '') {
                $body = Json::object($part, 'body');
                $attachments[] = new AttachmentInfo(
                    $name,
                    Json::string($part, 'mimeType'),
                    is_int($body['size'] ?? null) ? $body['size'] : 0,
                );
            }
        }

        return $attachments;
    }

    /**
     * The body of the media type given as UTF-8 text, the first there is; null without one.
     *
     * @param array<array-key, mixed> $payload
     */
    public static function bodyOf(array $payload, string $type): ?string
    {
        foreach (self::parts($payload) as $part) {
            if (Json::string($part, 'filename') === '' && strtolower(Json::string($part, 'mimeType')) === $type) {
                return self::body($part);
            }
        }

        return null;
    }

    /** @param array<array-key, mixed> $payload */
    private static function text(array $payload): string
    {
        $text = self::bodyOf($payload, 'text/plain');
        if ($text !== null) {
            return $text;
        }
        $html = self::bodyOf($payload, 'text/html');

        return $html === null ? '' : self::plain($html);
    }

    /**
     * A part's body as UTF-8 text. A body already valid UTF-8 is kept as it is whatever single-byte
     * charset it names: senders label UTF-8 as ISO-8859-2, and text really in such a charset is
     * hardly ever valid UTF-8 once it has an accented letter.
     *
     * @param array<array-key, mixed> $part
     */
    private static function body(array $part): string
    {
        $text = self::decode(Json::string(Json::object($part, 'body'), 'data'));
        $type = self::headers($part)['content-type'] ?? '';
        $charset = preg_match('/charset="?([A-Za-z0-9_.:-]+)"?/i', $type, $match) === 1 && isset($match[1])
            ? strtoupper($match[1])
            : 'UTF-8';
        $unicode = str_starts_with($charset, 'UTF') || str_starts_with($charset, 'UCS');
        if (!$unicode && mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }
        if ($charset !== 'UTF-8' && in_array($charset, array_map(strtoupper(...), mb_list_encodings()), true)) {
            $text = mb_convert_encoding($text, 'UTF-8', $charset);
        }

        return mb_scrub($text, 'UTF-8');
    }

    /**
     * An HTML body as plain text: no scripts or styles, line breaks kept, entities decoded. A body
     * the patterns cannot take (too large for PCRE) is made plain by strip_tags() alone.
     */
    private static function plain(string $html): string
    {
        try {
            return self::cleaned($html);
        } catch (PcreException) {
            return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
    }

    /** @throws PcreException a body the patterns cannot take */
    private static function cleaned(string $html): string
    {
        $html = preg_replace('#<(script|style|head)\b.*?</\1>#is', '', $html);
        $html = preg_replace('#<(br|/p|/div|/li|/tr|/h[1-6])\b[^>]*>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', mb_scrub($text, 'UTF-8'));
        $text = preg_replace('/\s*\n\s*(\n\s*)+/', "\n\n", $text);

        return trim($text);
    }
}
