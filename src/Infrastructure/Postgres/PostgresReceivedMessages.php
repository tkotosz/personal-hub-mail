<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ShowStatus\ReadModel\AnnouncedMessage;
use App\Application\ShowStatus\ReadModel\RecentMessages;
use App\Domain\MailMessage;
use App\Domain\ReceivedMessages;
use App\Infrastructure\MessageReceived;
use DateTimeImmutable;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * The messages announced, by id, in the service's PostgreSQL database (`received_messages`). A
 * message's id and its `mail.message.received` event (into the outbox table, through the same
 * connection) are saved in one transaction: the one open on the connection (an event handler's
 * deduplication), or one of its own.
 */
final readonly class PostgresReceivedMessages implements ReceivedMessages, RecentMessages
{
    public function __construct(private PDO $pdo, private EventRecorder $events)
    {
    }

    public function has(string $id): bool
    {
        try {
            $row = $this->pdo->prepare('SELECT 1 FROM received_messages WHERE id = ?');
            $row->execute([$id]);

            return $row->fetchColumn() !== false;
        } catch (PDOException $exception) {
            throw new RuntimeException('The messages could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function announce(MailMessage $message, DateTimeImmutable $at): bool
    {
        $own = !$this->pdo->inTransaction();
        try {
            if ($own) {
                $this->pdo->beginTransaction();
            }
            $insert = $this->pdo->prepare(
                'INSERT INTO received_messages (id, received_at, announced_at) VALUES (?, ?, ?) ON CONFLICT (id) DO NOTHING',
            );
            $insert->execute([$message->id, Times::write($message->receivedAt), Times::write($at)]);
            $new = $insert->rowCount() > 0;
            if ($new) {
                $this->events->record(MessageReceived::TYPE, $message->id, MessageReceived::data($message));
            }
            if ($own) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException('The message could not be announced: ' . $exception->getMessage(), 0, $exception);
        }

        return $new;
    }

    public function forgetBefore(DateTimeImmutable $before): int
    {
        try {
            $delete = $this->pdo->prepare('DELETE FROM received_messages WHERE announced_at < ?');
            $delete->execute([Times::write($before)]);

            return $delete->rowCount();
        } catch (PDOException $exception) {
            throw new RuntimeException('The messages could not be forgotten: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function recent(int $count): array
    {
        try {
            $rows = $this->pdo->prepare(
                'SELECT id, ' . Times::column('received_at') . ', ' . Times::column('announced_at')
                . ' FROM received_messages ORDER BY announced_at DESC, received_at DESC LIMIT :count',
            );
            $rows->bindValue('count', $count, PDO::PARAM_INT);
            $rows->execute();
            $messages = [];
            foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $row = is_array($row) ? $row : [];
                $messages[] = new AnnouncedMessage(
                    is_string($row['id'] ?? null) ? $row['id'] : throw new RuntimeException('A stored message has no id'),
                    Times::read($row['received_at'] ?? null) ?? throw new RuntimeException('A stored message has no time'),
                    Times::read($row['announced_at'] ?? null) ?? throw new RuntimeException('A stored message has no time'),
                );
            }

            return $messages;
        } catch (PDOException $exception) {
            throw new RuntimeException('The messages could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
