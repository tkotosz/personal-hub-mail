<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\CountLabel\CountLabel;
use App\Application\CountLabel\Data\LabelQuery;
use App\Application\EstimateConversations\Data\EstimateQuery;
use App\Application\EstimateConversations\EstimateConversations;
use App\Application\GetConversation\Data\ConversationQuery;
use App\Application\GetConversation\GetConversation;
use App\Application\ListConversations\Data\ConversationsQuery;
use App\Application\ListConversations\ListConversations;
use App\Application\ListLabels\Data\LabelsQuery;
use App\Application\ListLabels\ListLabels;
use App\Domain\Conversation;
use App\Domain\ConversationBatch;
use App\Domain\ConversationMessage;
use App\Domain\ConversationNotFound;
use App\Domain\FullConversation;
use App\Domain\Label;
use App\Domain\LabelCount;
use App\Domain\LabelNotFound;
use App\Domain\NotConnected;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The subgraph's fields for sorting mail: conversations and labels. Only the admin app asks for
 * them; none is a tool. No Gmail connection, and Gmail being down, are GraphQL errors.
 */
final readonly class ConversationFields
{
    private const int BATCH = 15;

    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @return array<string, callable(mixed, array<string, mixed>): mixed> */
    public function resolvers(): array
    {
        return [
            'Query.mailConversations' => fn (mixed $root, array $args): array => $this->conversations($args),
            'Query.mailConversationEstimate' => fn (mixed $root, array $args): int => $this->estimate($args),
            'Query.mailConversation' => fn (mixed $root, array $args): ?array => $this->conversation($args),
            'Query.mailLabels' => fn (): array => $this->labels(),
            'Query.mailLabelCount' => fn (mixed $root, array $args): ?array => $this->count($args),
        ];
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array<string, mixed>
     */
    private function conversations(array $args): array
    {
        $found = $this->pipelines->run(ListConversations::class, new ConversationsQuery(
            Values::string($args['search'] ?? null),
            Values::strings($args['labelIds'] ?? null),
            Values::strings($args['exclude'] ?? null),
            is_int($args['first'] ?? null) ? $args['first'] : self::BATCH,
        ));

        return match (true) {
            $found instanceof ConversationBatch => [
                'nodes' => array_map(self::conversationOf(...), $found->conversations),
                'hasMore' => $found->more,
            ],
            default => throw self::problem($found),
        };
    }

    /** @param array<array-key, mixed> $args */
    private function estimate(array $args): int
    {
        $estimate = $this->pipelines->run(EstimateConversations::class, new EstimateQuery(
            Values::string($args['search'] ?? null),
            Values::strings($args['labelIds'] ?? null),
        ));

        return is_int($estimate) ? $estimate : throw self::problem($estimate);
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array<string, mixed>|null
     */
    private function conversation(array $args): ?array
    {
        $found = $this->pipelines->run(
            GetConversation::class,
            new ConversationQuery(Values::string($args['conversationId'] ?? null)),
        );

        return match (true) {
            $found instanceof FullConversation => [
                'conversationId' => $found->id,
                'subject' => $found->subject,
                'messages' => array_map(self::messageOf(...), $found->messages),
            ],
            $found instanceof ConversationNotFound => null,
            default => throw self::problem($found),
        };
    }

    /** @return list<array<string, mixed>> */
    private function labels(): array
    {
        $labels = $this->pipelines->run(ListLabels::class, new LabelsQuery());

        return is_array($labels)
            ? array_map(static fn (Label $l): array => ['labelId' => $l->id, 'name' => $l->name], $labels)
            : throw self::problem($labels);
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array<string, mixed>|null
     */
    private function count(array $args): ?array
    {
        $count = $this->pipelines->run(CountLabel::class, new LabelQuery(Values::string($args['labelId'] ?? null)));

        return match (true) {
            $count instanceof LabelCount => ['conversations' => $count->conversations, 'unread' => $count->unread],
            $count instanceof LabelNotFound => null,
            default => throw self::problem($count),
        };
    }

    private static function problem(NotConnected|BrokenPipe $problem): RuntimeException
    {
        return $problem instanceof NotConnected
            ? new RuntimeException(Values::notConnected($problem))
            : new RuntimeException('Gmail could not be read', 0, $problem->exception);
    }

    /** @return array<string, mixed> */
    private static function conversationOf(Conversation $conversation): array
    {
        return [
            'conversationId' => $conversation->id,
            'from' => $conversation->from === null ? null : Values::address($conversation->from),
            'subject' => $conversation->subject,
            'lastMessageAt' => Values::time($conversation->lastMessageAt),
            'preview' => $conversation->preview,
            'messageCount' => $conversation->messageCount,
            'hasAttachment' => $conversation->hasAttachment,
            'labelIds' => $conversation->labelIds,
            'unsubscribe' => $conversation->unsubscribe === null ? null : [
                'way' => $conversation->unsubscribe->way->value,
                'address' => $conversation->unsubscribe->address,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function messageOf(ConversationMessage $message): array
    {
        return [
            'messageId' => $message->id,
            'from' => $message->from === null ? null : Values::address($message->from),
            'to' => array_map(Values::address(...), $message->to),
            'cc' => array_map(Values::address(...), $message->cc),
            'sentAt' => Values::time($message->sentAt),
            'preview' => $message->preview,
            'html' => $message->html,
            'text' => $message->text,
            'attachments' => array_map(Values::attachment(...), $message->attachments),
        ];
    }
}
