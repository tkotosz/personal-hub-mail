<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use App\Domain\Conversation;
use App\Domain\ConversationMessage;
use App\Domain\FullConversation;
use App\Domain\Unsubscribe;
use RuntimeException;

/**
 * A conversation as Gmail's API gives it, a thread, read into a card (`format=metadata`) or in full
 * (`format=full`). What is not as documented throws.
 */
final readonly class GmailThread
{
    /** @param array<array-key, mixed> $thread */
    public static function card(array $thread): Conversation
    {
        $messages = self::messages($thread);
        $last = $messages[count($messages) - 1];
        $headers = GmailMessage::headers(Json::object($last, 'payload'));

        return new Conversation(
            Json::string($thread, 'id'),
            AddressList::parse($headers['from'] ?? '')[0] ?? null,
            self::subject($headers),
            GmailMessage::receivedAt($last),
            self::preview($last),
            count($messages),
            // the metadata format lists no parts; a mixed message nearly always has an attachment
            array_any($messages, static fn (array $message): bool => Json::string(
                Json::object($message, 'payload'),
                'mimeType',
            ) === 'multipart/mixed'),
            array_values(array_unique(array_merge(...array_map(
                static fn (array $message): array => Json::strings($message, 'labelIds'),
                $messages,
            )))),
            self::unsubscribe($messages),
        );
    }

    /** @param array<array-key, mixed> $thread */
    public static function full(array $thread): FullConversation
    {
        $subject = '';
        $messages = [];
        foreach (array_reverse(self::messages($thread)) as $message) {
            $payload = Json::object($message, 'payload');
            $headers = GmailMessage::headers($payload);
            $subject = $subject === '' ? self::subject($headers) : $subject;
            $html = GmailMessage::bodyOf($payload, 'text/html');
            $messages[] = new ConversationMessage(
                Json::string($message, 'id'),
                AddressList::parse($headers['from'] ?? '')[0] ?? null,
                AddressList::parse($headers['to'] ?? ''),
                AddressList::parse($headers['cc'] ?? ''),
                GmailMessage::receivedAt($message),
                self::preview($message),
                $html,
                $html === null ? GmailMessage::bodyOf($payload, 'text/plain') : null,
                GmailMessage::attachments($payload),
            );
        }

        return new FullConversation(Json::string($thread, 'id'), $subject, $messages);
    }

    /**
     * @param array<array-key, mixed> $thread
     * @return non-empty-list<array<array-key, mixed>>
     */
    private static function messages(array $thread): array
    {
        $messages = Json::objects($thread, 'messages');

        return $messages === [] ? throw new RuntimeException('A Gmail thread without messages') : $messages;
    }

    /** @param array<string, string> $headers */
    private static function subject(array $headers): string
    {
        return trim(EncodedWords::decode($headers['subject'] ?? ''));
    }

    /**
     * Gmail's preview is text escaped for HTML.
     *
     * @param array<array-key, mixed> $message
     */
    private static function preview(array $message): string
    {
        return html_entity_decode(Json::string($message, 'snippet'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @param list<array<array-key, mixed>> $messages oldest first */
    private static function unsubscribe(array $messages): ?Unsubscribe
    {
        foreach (array_reverse($messages) as $message) {
            $headers = GmailMessage::headers(Json::object($message, 'payload'));
            $way = UnsubscribeHeader::parse(
                $headers['list-unsubscribe'] ?? '',
                $headers['list-unsubscribe-post'] ?? '',
            );
            if ($way !== null) {
                return $way;
            }
        }

        return null;
    }
}
