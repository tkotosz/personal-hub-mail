<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\HistoryId;
use App\Domain\Mailbox;
use App\Domain\MailboxState;
use App\Domain\WatchStarted;
use DateTimeImmutable;
use PDO;
use PDOException;
use RuntimeException;

/**
 * The mailbox's state in the service's PostgreSQL database (`migrations/001-mail.sql`, one row).
 * Each change is one UPDATE of its own columns: a push the web process records while the worker
 * reads is never overwritten. History ids are NUMERIC, so "the newer one" is GREATEST().
 */
final readonly class PostgresMailbox implements MailboxState
{
    public function __construct(private PDO $pdo)
    {
    }

    public function current(): Mailbox
    {
        $times = implode(', ', array_map(Times::column(...), [
            'last_notification_at', 'last_read_at', 'watched_at', 'watch_expires_at', 'watch_tried_at',
            'last_gap_at', 'problem_at',
        ]));
        try {
            $row = $this->pdo->query(
                'SELECT history_id::text AS history_id, notified_history_id::text AS notified_history_id, '
                . "read_wanted, gaps, problem, $times FROM mailbox WHERE id = 1",
            );
            $row = $row === false ? false : $row->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            throw new RuntimeException('The mailbox could not be read: ' . $exception->getMessage(), 0, $exception);
        }
        if (!is_array($row)) {
            throw new RuntimeException('The mailbox row is missing (migrations/001-mail.sql makes it)');
        }

        return new Mailbox(
            self::historyId($row['history_id'] ?? null),
            self::historyId($row['notified_history_id'] ?? null),
            Times::read($row['last_notification_at'] ?? null),
            Times::read($row['last_read_at'] ?? null),
            ($row['read_wanted'] ?? false) === true,
            Times::read($row['watched_at'] ?? null),
            Times::read($row['watch_expires_at'] ?? null),
            Times::read($row['watch_tried_at'] ?? null),
            is_int($row['gaps'] ?? null) ? $row['gaps'] : 0,
            Times::read($row['last_gap_at'] ?? null),
            is_string($row['problem'] ?? null) ? $row['problem'] : null,
            Times::read($row['problem_at'] ?? null),
        );
    }

    public function notified(HistoryId $historyId, DateTimeImmutable $at): void
    {
        $this->update(
            'notified_history_id = GREATEST(COALESCE(notified_history_id, 0), CAST(:history AS NUMERIC)), '
            . 'last_notification_at = :at',
            ['history' => $historyId->asString(), 'at' => Times::write($at)],
        );
    }

    public function read(HistoryId $upTo, DateTimeImmutable $at, bool $gap): void
    {
        $this->update(
            'history_id = GREATEST(COALESCE(history_id, 0), CAST(:history AS NUMERIC)), last_read_at = :at, '
            . 'read_wanted = FALSE, problem = NULL, problem_at = NULL'
            . ($gap ? ', gaps = gaps + 1, last_gap_at = :at' : ''),
            ['history' => $upTo->asString(), 'at' => Times::write($at)],
        );
    }

    public function watchTried(DateTimeImmutable $at): void
    {
        $this->update('watch_tried_at = :at', ['at' => Times::write($at)]);
    }

    public function watched(WatchStarted $watch, DateTimeImmutable $at): void
    {
        $this->update(
            'watched_at = :at, watch_expires_at = :expires, read_wanted = TRUE, problem = NULL, problem_at = NULL, '
            . 'history_id = COALESCE(history_id, CAST(:history AS NUMERIC))',
            [
                'at' => Times::write($at),
                'expires' => Times::write($watch->expiresAt),
                'history' => $watch->historyId->asString(),
            ],
        );
    }

    public function failed(string $problem, DateTimeImmutable $at): void
    {
        $this->update('problem = :problem, problem_at = :at', ['problem' => $problem, 'at' => Times::write($at)]);
    }

    /** @param array<string, string|null> $values */
    private function update(string $set, array $values): void
    {
        try {
            $this->pdo->prepare("UPDATE mailbox SET $set WHERE id = 1")->execute($values);
        } catch (PDOException $exception) {
            throw new RuntimeException('The mailbox could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    private static function historyId(mixed $value): ?HistoryId
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            return null;
        }

        return HistoryId::from($value) ?? throw new RuntimeException("A stored history id is no number: $value");
    }
}
