<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Announcements;
use App\Domain\LabelChange;
use App\Domain\SentMail;
use App\Domain\UpdatedMessage;
use App\Infrastructure\MessageChanged;
use PDO;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * The events of the changes made in the mailbox, in the outbox, in a transaction of their own. Gmail
 * made the change already: when the database is down the events are lost, and a warning logged.
 */
final readonly class PostgresAnnouncements implements Announcements
{
    public function __construct(private PDO $pdo, private EventRecorder $events, private LoggerInterface $logger)
    {
    }

    public function changed(UpdatedMessage $message, LabelChange $change): void
    {
        $this->record($message->id, MessageChanged::events($message->id, $change));
    }

    public function sent(SentMail $mail): void
    {
        $this->record($mail->id, ['mail.message.sent' => ['id' => $mail->id]]);
    }

    /** @param array<string, array<string, mixed>> $events the data by the event's type */
    private function record(string $messageId, array $events): void
    {
        if ($events === []) {
            return;
        }
        try {
            $this->pdo->beginTransaction();
            foreach ($events as $type => $data) {
                $this->events->record($type, $messageId, $data);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->logger->warning('What changed in the mailbox could not be announced: {message}', [
                'message' => $exception->getMessage(),
                'events' => array_keys($events),
            ]);
            $this->rollBack();
        }
    }

    private function rollBack(): void
    {
        try {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        } catch (Throwable) {
            // the connection is gone, and the transaction with it
        }
    }
}
