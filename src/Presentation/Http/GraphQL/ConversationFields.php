<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ChangeConversations\ChangeConversations;
use App\Application\ChangeConversations\Data\AskedChange;
use App\Application\ChangeConversations\Data\ConversationsToChange;
use App\Application\CountLabel\CountLabel;
use App\Application\CountLabel\Data\LabelQuery;
use App\Application\CreateLabel\CreateLabel;
use App\Application\CreateLabel\Data\LabelToCreate;
use App\Application\EstimateConversations\Data\EstimateQuery;
use App\Application\EstimateConversations\EstimateConversations;
use App\Application\GetConversation\Data\ConversationQuery;
use App\Application\GetConversation\GetConversation;
use App\Application\ListConversations\Data\ConversationsQuery;
use App\Application\ListConversations\ListConversations;
use App\Application\ListLabels\Data\LabelsQuery;
use App\Application\ListLabels\ListLabels;
use App\Application\UnsubscribeFromSender\Data\SenderToLeave;
use App\Application\UnsubscribeFromSender\UnsubscribeFromSender;
use App\Domain\ChangedConversations;
use App\Domain\Conversation;
use App\Domain\ConversationBatch;
use App\Domain\ConversationMessage;
use App\Domain\ConversationNotFound;
use App\Domain\FullConversation;
use App\Domain\InvalidChange;
use App\Domain\InvalidLabelName;
use App\Domain\Label;
use App\Domain\LabelCount;
use App\Domain\LabelExists;
use App\Domain\LabelNotFound;
use App\Domain\NoOneRequestWayOut;
use App\Domain\NotConnected;
use App\Domain\SenderAnswer;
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
            'Mutation.changeMailConversations' => fn (mixed $root, array $args): array => $this->change($args),
            'Mutation.createMailLabel' => fn (mixed $root, array $args): array => $this->createLabel($args),
            'Mutation.unsubscribeMailConversation' => fn (mixed $root, array $args): array => $this->unsubscribe(
                $args,
            ),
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

    /**
     * @param array<array-key, mixed> $args
     * @return array<string, mixed>
     */
    private function change(array $args): array
    {
        $asked = [];
        foreach (Values::object(Values::object($args, 'input'), 'changes') as $change) {
            $change = is_array($change) ? $change : [];
            $asked[] = new AskedChange(
                Values::string($change['conversationId'] ?? null),
                Values::strings($change['addLabelIds'] ?? null),
                Values::strings($change['removeLabelIds'] ?? null),
                is_bool($change['trash'] ?? null) ? $change['trash'] : null,
            );
        }
        $changed = $this->pipelines->run(ChangeConversations::class, new ConversationsToChange($asked));

        return match (true) {
            $changed instanceof ChangedConversations => [
                'failedConversationIds' => $changed->failedIds,
                'userErrors' => [],
            ],
            // nothing was changed: the caller puts every one of them back
            $changed instanceof InvalidChange => [
                'failedConversationIds' => array_column($asked, 'conversationId'),
                ...Values::failed(['input', 'changes'], 'INVALID', $changed->reason),
            ],
            $changed instanceof NotConnected => [
                'failedConversationIds' => array_column($asked, 'conversationId'),
                ...Values::failed(null, strtoupper($changed->reason), Values::notConnected($changed)),
            ],
            $changed instanceof BrokenPipe => throw self::problem($changed),
        };
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array<string, mixed>
     */
    private function createLabel(array $args): array
    {
        $label = $this->pipelines->run(
            CreateLabel::class,
            new LabelToCreate(Values::string(Values::object($args, 'input')['name'] ?? null)),
        );

        return match (true) {
            $label instanceof Label => [
                'label' => ['labelId' => $label->id, 'name' => $label->name],
                'userErrors' => [],
            ],
            $label instanceof InvalidLabelName => Values::failed(['input', 'name'], 'INVALID', $label->reason),
            $label instanceof LabelExists => Values::failed(
                ['input', 'name'],
                'EXISTS',
                "There is already a label named \"$label->name\".",
            ),
            $label instanceof NotConnected => Values::failed(
                null,
                strtoupper($label->reason),
                Values::notConnected($label),
            ),
            $label instanceof BrokenPipe => throw self::problem($label),
        };
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array<string, mixed>
     */
    private function unsubscribe(array $args): array
    {
        $answer = $this->pipelines->run(
            UnsubscribeFromSender::class,
            new SenderToLeave(Values::string(Values::object($args, 'input')['conversationId'] ?? null)),
        );

        return match (true) {
            $answer instanceof SenderAnswer => ['answer' => $answer->value, 'userErrors' => []],
            $answer instanceof NoOneRequestWayOut => Values::failed(
                ['input', 'conversationId'],
                'NOT_OFFERED',
                'No message of it offers to unsubscribe with one request.',
            ),
            $answer instanceof ConversationNotFound => Values::failed(
                ['input', 'conversationId'],
                'NOT_FOUND',
                'No conversation with that id.',
            ),
            $answer instanceof NotConnected => Values::failed(
                null,
                strtoupper($answer->reason),
                Values::notConnected($answer),
            ),
            $answer instanceof BrokenPipe => throw self::problem($answer),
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
