<?php

declare(strict_types=1);

namespace App\Tests\Doubles;

use App\Domain\AddedMessage;
use App\Domain\Address;
use App\Domain\AttachmentContent;
use App\Domain\AttachmentInfo;
use App\Domain\AttachmentNotFound;
use App\Domain\Gmail;
use App\Domain\HistoryChanges;
use App\Domain\HistoryExpired;
use App\Domain\HistoryId;
use App\Domain\LabelChange;
use App\Domain\LabelNotFound;
use App\Domain\MailMessage;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;
use App\Domain\OutgoingMail;
use App\Domain\SentMail;
use App\Domain\UnreadableMessage;
use App\Domain\UpdatedMessage;
use App\Domain\WatchStarted;
use DateTimeImmutable;
use LogicException;
use Psr\Clock\ClockInterface;
use RuntimeException;

use function Safe\preg_match;

/**
 * A mailbox in memory in place of Gmail: messages arrive (each a step of its history), labels
 * change, history can be gone up to a point, the connection can be missing and Gmail can be down.
 * It keeps what was sent and how often a watch was started. A label change is a point in the
 * history that adds no message, as in Gmail.
 */
final class StandInGmail implements Gmail
{
    /** the system labels of every mailbox that a change can touch */
    private const array SYSTEM_LABELS = [
        'INBOX', 'UNREAD', 'STARRED', 'IMPORTANT',
        'CATEGORY_PERSONAL', 'CATEGORY_SOCIAL', 'CATEGORY_PROMOTIONS', 'CATEGORY_UPDATES', 'CATEGORY_FORUMS',
    ];

    /** why there is no connection; null: connected */
    public ?string $notConnected = null;
    public bool $down = false;
    /** the history before this point is gone (Gmail answers 404) */
    public int $historyKeptFrom = 0;
    public int $watches = 0;
    /** @var list<string> messages whose answer cannot be read */
    public array $unreadable = [];
    /** @var list<OutgoingMail> */
    public array $sent = [];
    /** @var list<string> the owner's own labels (the system labels are always there) */
    public array $userLabels = [];
    private int $history = 1000;
    /** @var array<non-empty-string, array{MailMessage, int, array<string, string>}> message, history point added, attachments' bytes by name */
    private array $messages = [];

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    /**
     * A message arrives in the mailbox (a new point in its history).
     *
     * @param list<string> $labels
     * @param array<string, string> $attachments bytes by file name
     */
    public function arrive(
        string $id,
        string $from,
        string $subject,
        array $labels,
        array $attachments = [],
        string $text = '',
    ): void {
        if ($id === '') {
            throw new LogicException('a message needs an id');
        }
        ++$this->history;
        $sender = preg_match('/^(.*)<(.+)>$/', $from, $match) === 1 && isset($match[1], $match[2])
            ? new Address(trim($match[2]), trim($match[1]) === '' ? null : trim($match[1]))
            : new Address($from);
        $infos = [];
        foreach ($attachments as $name => $bytes) {
            $infos[] = new AttachmentInfo($name, 'application/pdf', strlen($bytes));
        }
        $this->messages[$id] = [
            new MailMessage(
                $id,
                "thread-$id",
                $sender,
                [new Address('owner@example.org')],
                $subject,
                $this->clock->now(),
                $labels,
                $infos,
                $text,
            ),
            $this->history,
            $attachments,
        ];
    }

    /** A change that adds no message (a label changed). */
    public function changeSomething(): void
    {
        ++$this->history;
    }

    /** A message deleted for good. */
    public function delete(string $id): void
    {
        unset($this->messages[$id]);
        ++$this->history;
    }

    public function point(): HistoryId
    {
        return HistoryId::from((string) $this->history) ?? throw new LogicException('no history id');
    }

    public function watch(): WatchStarted|NotConnected
    {
        $this->available();
        if ($this->notConnected !== null) {
            return new NotConnected($this->notConnected);
        }
        ++$this->watches;

        return new WatchStarted($this->point(), $this->clock->now()->modify('+7 days'));
    }

    public function history(HistoryId $after): HistoryChanges|HistoryExpired|NotConnected
    {
        $this->available();
        if ($this->notConnected !== null) {
            return new NotConnected($this->notConnected);
        }
        if ((int) $after->asString() < $this->historyKeptFrom) {
            return new HistoryExpired();
        }
        $added = [];
        foreach ($this->messages as $id => [$message, $point]) {
            if ($point > (int) $after->asString()) {
                $added[] = new AddedMessage($id, $message->labels);
            }
        }

        return new HistoryChanges($added, $this->point());
    }

    public function currentHistoryId(): HistoryId|NotConnected
    {
        $this->available();

        return $this->notConnected !== null ? new NotConnected($this->notConnected) : $this->point();
    }

    public function receivedSince(DateTimeImmutable $since): array|NotConnected
    {
        $this->available();
        if ($this->notConnected !== null) {
            return new NotConnected($this->notConnected);
        }
        $listed = [];
        foreach ($this->messages as $id => [$message]) {
            // Gmail's search leaves out drafts, sent mail, spam and trash, and gives no labels
            if ($message->receivedAt >= $since && $message->isNewMail()) {
                $listed[] = new AddedMessage($id, []);
            }
        }

        return $listed;
    }

    public function message(string $id): MailMessage|MessageNotFound|UnreadableMessage|NotConnected
    {
        $this->available();
        if (in_array($id, $this->unreadable, true)) {
            return new UnreadableMessage($id);
        }
        if ($this->notConnected !== null) {
            return new NotConnected($this->notConnected);
        }

        return isset($this->messages[$id]) ? $this->messages[$id][0] : new MessageNotFound($id);
    }

    public function attachment(
        string $messageId,
        string $name,
    ): AttachmentContent|MessageNotFound|AttachmentNotFound|NotConnected {
        $message = $this->message($messageId);
        if ($message instanceof UnreadableMessage) {
            throw new LogicException('an unreadable message has no attachments here');
        }
        if (!$message instanceof MailMessage) {
            return $message;
        }
        $bytes = $this->messages[$messageId][2][$name] ?? null;

        return $bytes === null
            ? new AttachmentNotFound($messageId, $name)
            : new AttachmentContent($name, 'application/pdf', $bytes, $message->receivedAt);
    }

    public function update(
        string $messageId,
        LabelChange $change,
    ): UpdatedMessage|MessageNotFound|LabelNotFound|NotConnected {
        $this->available();
        if ($this->notConnected !== null) {
            return new NotConnected($this->notConnected);
        }
        foreach ([...$change->add, ...$change->remove] as $name) {
            if (self::named($name, [...self::SYSTEM_LABELS, ...$this->userLabels]) === null) {
                return new LabelNotFound($name);
            }
        }
        if (!isset($this->messages[$messageId])) {
            return new MessageNotFound($messageId);
        }
        [$message, $point, $attachments] = $this->messages[$messageId];
        $labels = array_values(array_filter(
            $message->labels,
            static fn (string $label): bool => self::named($label, $change->remove) === null,
        ));
        foreach ($change->add as $name) {
            if (self::named($name, $labels) === null) {
                $labels[] = self::named($name, [...self::SYSTEM_LABELS, ...$this->userLabels]) ?? $name;
            }
        }
        $this->messages[$messageId] = [
            new MailMessage(
                $message->id,
                $message->threadId,
                $message->from,
                $message->to,
                $message->subject,
                $message->receivedAt,
                $labels,
                $message->attachments,
                $message->text,
            ),
            $point,
            $attachments,
        ];
        $this->changeSomething();

        return new UpdatedMessage($messageId, $labels);
    }

    /** The labels of a message as they are now. */
    public function labelsOf(string $id): string
    {
        return implode(', ', isset($this->messages[$id]) ? $this->messages[$id][0]->labels : []);
    }

    public function send(OutgoingMail $mail): SentMail|NotConnected
    {
        $this->available();
        if ($this->notConnected !== null) {
            return new NotConnected($this->notConnected);
        }
        $this->sent[] = $mail;

        return new SentMail('sent-' . count($this->sent));
    }

    /**
     * The label of the list with that name, its case aside, as Gmail names labels.
     *
     * @param list<string> $labels
     */
    private static function named(string $name, array $labels): ?string
    {
        foreach ($labels as $label) {
            if (strtolower($label) === strtolower($name)) {
                return $label;
            }
        }

        return null;
    }

    private function available(): void
    {
        if ($this->down) {
            throw new RuntimeException('Gmail did not answer');
        }
    }
}
