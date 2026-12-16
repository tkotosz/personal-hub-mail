<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\GetMessage\Data\MessageQuery;
use App\Application\GetMessage\GetMessage;
use App\Application\SaveAttachment\Data\AttachmentToSave;
use App\Application\SaveAttachment\SaveAttachment;
use App\Application\SendMail\Data\MailToSend;
use App\Application\SendMail\SendMail;
use App\Application\ShowStatus\Data\MailStatus;
use App\Application\ShowStatus\Data\StatusQuery;
use App\Application\ShowStatus\ReadModel\AnnouncedMessage;
use App\Application\ShowStatus\ShowStatus;
use App\Application\UpdateMessage\Data\MessageUpdate;
use App\Application\UpdateMessage\UpdateMessage;
use App\Application\WatchMailbox\Data\WatchRequest;
use App\Application\WatchMailbox\WatchMailbox;
use App\Domain\Address;
use App\Domain\AttachmentInfo;
use App\Domain\AttachmentNotFound;
use App\Domain\FileNotFound;
use App\Domain\InvalidChange;
use App\Domain\InvalidMail;
use App\Domain\LabelNotFound;
use App\Domain\MailMessage;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;
use App\Domain\SavedFile;
use App\Domain\SentMail;
use App\Domain\UnreadableMessage;
use App\Domain\UpdatedMessage;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field resolved
 * by running a use case. Expected problems (no Gmail connection, no such message, mail that cannot
 * be sent) come back as `userErrors`, or as null for a message not found; Gmail or a store that is
 * down (a `BrokenPipe`) is a GraphQL error, as the conventions say.
 */
final class AdminSubgraph
{
    /** the most announcements a status lists */
    private const int RECENT = 50;

    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.mailStatus' => fn (): array => $this->status(),
                'MailStatus.recentMessages' => static fn (mixed $status, array $args): array => array_slice(
                    is_array($status) && is_array($status['recent'] ?? null) ? $status['recent'] : [],
                    0,
                    max(0, is_int($args['first'] ?? null) ? $args['first'] : 10),
                ),
                'Query.mailMessage' => fn (mixed $root, array $args): ?array => $this->message($args),
                'Mutation.saveMailAttachment' => fn (mixed $root, array $args): array => $this->saveAttachment($args),
                'Mutation.sendMail' => fn (mixed $root, array $args): array => $this->send($args),
                'Mutation.updateMailMessage' => fn (mixed $root, array $args): array => $this->update($args),
                'Mutation.renewMailWatch' => fn (): array => $this->renew(),
            ],
        );
    }

    /** @return array<string, mixed> */
    private function status(): array
    {
        $status = $this->pipelines->run(ShowStatus::class, new StatusQuery(self::RECENT));
        if ($status instanceof BrokenPipe) {
            throw new RuntimeException('The mailbox could not be read', 0, $status->exception);
        }

        return self::statusOf($status);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>|null
     */
    private function message(array $args): ?array
    {
        $id = is_string($args['messageId'] ?? null) ? $args['messageId'] : '';
        $message = $this->pipelines->run(GetMessage::class, new MessageQuery($id));

        return match (true) {
            $message instanceof MailMessage => self::messageOf($message),
            $message instanceof MessageNotFound => null,
            $message instanceof UnreadableMessage => throw new RuntimeException(
                "Gmail's answer for the message could not be read",
            ),
            $message instanceof NotConnected => throw new RuntimeException(self::notConnected($message)),
            $message instanceof BrokenPipe => throw new RuntimeException(
                'The message could not be read from Gmail',
                0,
                $message->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function saveAttachment(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $saved = $this->pipelines->run(SaveAttachment::class, new AttachmentToSave(
            is_string($input['messageId'] ?? null) ? $input['messageId'] : '',
            is_string($input['name'] ?? null) ? $input['name'] : '',
        ));

        return match (true) {
            $saved instanceof SavedFile => ['fileId' => $saved->id, 'path' => $saved->path, 'userErrors' => []],
            $saved instanceof MessageNotFound => self::failed(
                ['input', 'messageId'],
                'NOT_FOUND',
                'No message with that id.',
            ),
            $saved instanceof AttachmentNotFound => self::failed(
                ['input', 'name'],
                'NOT_FOUND',
                'The message has no attachment with that name.',
            ),
            $saved instanceof NotConnected => self::failed(
                null,
                strtoupper($saved->reason),
                self::notConnected($saved),
            ),
            $saved instanceof BrokenPipe => throw new RuntimeException(
                'The attachment could not be saved',
                0,
                $saved->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function send(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $sent = $this->pipelines->run(SendMail::class, new MailToSend(
            self::strings($input['to'] ?? null),
            is_string($input['subject'] ?? null) ? $input['subject'] : '',
            is_string($input['text'] ?? null) ? $input['text'] : '',
            self::strings($input['attachments'] ?? null),
        ));

        return match (true) {
            $sent instanceof SentMail => ['messageId' => $sent->id, 'userErrors' => []],
            $sent instanceof InvalidMail => self::failed(['input', $sent->field], 'INVALID', $sent->reason),
            $sent instanceof FileNotFound => self::failed(
                ['input', 'attachments'],
                'NOT_FOUND',
                "No file at $sent->path that mail may read (its own folder, mail/).",
            ),
            $sent instanceof NotConnected => self::failed(null, strtoupper($sent->reason), self::notConnected($sent)),
            $sent instanceof BrokenPipe => throw new RuntimeException(
                'The mail could not be sent',
                0,
                $sent->exception,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function update(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $add = self::strings($input['addLabels'] ?? null);
        $updated = $this->pipelines->run(UpdateMessage::class, new MessageUpdate(
            is_string($input['messageId'] ?? null) ? $input['messageId'] : '',
            is_bool($input['inbox'] ?? null) ? $input['inbox'] : null,
            is_bool($input['read'] ?? null) ? $input['read'] : null,
            $add,
            self::strings($input['removeLabels'] ?? null),
        ));

        return match (true) {
            $updated instanceof UpdatedMessage => [
                'messageId' => $updated->id,
                'labels' => $updated->labels,
                'userErrors' => [],
            ],
            $updated instanceof InvalidChange => self::failed(
                $updated->field === null ? null : ['input', $updated->field],
                'INVALID',
                $updated->reason,
            ),
            $updated instanceof LabelNotFound => self::failed(
                ['input', in_array($updated->name, $add, true) ? 'addLabels' : 'removeLabels'],
                'LABEL_NOT_FOUND',
                "No label named \"$updated->name\" (mail never makes labels).",
            ),
            $updated instanceof MessageNotFound => self::failed(
                ['input', 'messageId'],
                'NOT_FOUND',
                'No message with that id.',
            ),
            $updated instanceof NotConnected => self::failed(
                null,
                strtoupper($updated->reason),
                self::notConnected($updated),
            ),
            $updated instanceof BrokenPipe => throw new RuntimeException(
                'The message could not be changed',
                0,
                $updated->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private function renew(): array
    {
        $watched = $this->pipelines->run(WatchMailbox::class, new WatchRequest(false));
        if ($watched instanceof BrokenPipe) {
            throw new RuntimeException('The watch could not be renewed', 0, $watched->exception);
        }

        return [
            'status' => $this->status(),
            'userErrors' => $watched instanceof NotConnected
                ? [['path' => null, 'code' => strtoupper($watched->reason), 'message' => self::notConnected($watched)]]
                : [],
        ];
    }

    /**
     * @param list<string>|null $path
     * @return array<string, mixed>
     */
    private static function failed(?array $path, string $code, string $message): array
    {
        return ['userErrors' => [['path' => $path, 'code' => $code, 'message' => $message]]];
    }

    private static function notConnected(NotConnected $problem): string
    {
        return match ($problem->reason) {
            'not_configured' => "Gmail's push is not set up on this server.",
            'missing_scope' => 'The Gmail connection lacks a permission mail needs: connect it again with every scope.',
            'failing' => 'The Gmail connection fails: connect it again on the Connections screen.',
            default => 'mail has no Gmail connection: connect Gmail and grant it to mail on the Connections screen.',
        };
    }

    /** @return array<string, mixed> */
    private static function statusOf(MailStatus $status): array
    {
        $mailbox = $status->mailbox;

        return [
            'problem' => $mailbox->problem === null ? null : strtoupper($mailbox->problem),
            'problemAt' => self::time($mailbox->problemAt),
            'watchedAt' => self::time($mailbox->watchedAt),
            'watchExpiresAt' => self::time($mailbox->watchExpiresAt),
            'lastNotificationAt' => self::time($mailbox->lastNotificationAt),
            'lastReadAt' => self::time($mailbox->lastReadAt),
            'gaps' => $mailbox->gaps,
            'lastGapAt' => self::time($mailbox->lastGapAt),
            'recent' => array_map(static fn (AnnouncedMessage $m): array => [
                'messageId' => $m->id,
                'receivedAt' => self::time($m->receivedAt),
                'announcedAt' => self::time($m->announcedAt),
                'gmailUrl' => self::gmailUrl($m->id),
            ], $status->recent),
        ];
    }

    /** @return array<string, mixed> */
    private static function messageOf(MailMessage $message): array
    {
        return [
            'messageId' => $message->id,
            'threadId' => $message->threadId,
            'from' => $message->from === null ? null : self::address($message->from),
            'to' => array_map(self::address(...), $message->to),
            'subject' => $message->subject,
            'receivedAt' => self::time($message->receivedAt),
            'labels' => $message->labels,
            'attachments' => array_map(static fn (AttachmentInfo $a): array => [
                'name' => $a->name,
                'mimeType' => $a->mimeType,
                'size' => $a->size,
            ], $message->attachments),
            'text' => $message->text,
            'gmailUrl' => self::gmailUrl($message->id),
        ];
    }

    /** @return array{address: string, name: string|null} */
    private static function address(Address $address): array
    {
        return ['address' => $address->address, 'name' => $address->name];
    }

    /** The message in Gmail on the web (the first signed-in account). */
    private static function gmailUrl(string $id): string
    {
        return 'https://mail.google.com/mail/u/0/#all/' . rawurlencode($id);
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    private static function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
