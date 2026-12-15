<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Safe\Exceptions\DatetimeException;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

use function Safe\strtotime;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `mail_…`, read from the
 * database at each scrape: the events waiting in the outbox (an outbox that does not drain means
 * the worker or the broker is down; the platform's alert reads it), the seconds until the Gmail
 * watch ends (0 without one: no new mail is announced), and the messages announced in 30 days.
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        return implode("\n", [
            '# HELP mail_outbox_pending Events recorded and not yet sent to the broker.',
            '# TYPE mail_outbox_pending gauge',
            'mail_outbox_pending ' . $this->count('outbox'),
            '# HELP mail_watch_expires_in_seconds Seconds until Gmail stops announcing new mail (0: no watch).',
            '# TYPE mail_watch_expires_in_seconds gauge',
            'mail_watch_expires_in_seconds ' . $this->watchExpiresIn(),
            '# HELP mail_messages_announced Messages announced in the last 30 days.',
            '# TYPE mail_messages_announced gauge',
            'mail_messages_announced ' . $this->count('received_messages'),
        ]) . "\n";
    }

    private function watchExpiresIn(): int
    {
        $row = $this->pdo->query('SELECT watch_expires_at FROM mailbox WHERE id = 1');
        $at = $row === false ? false : $row->fetchColumn();
        if (!is_string($at)) {
            return 0;
        }
        try {
            // PostgreSQL writes a timestamptz as `2026-12-22 08:00:00.123+00`, which strtotime() reads
            return max(0, strtotime($at) - time());
        } catch (DatetimeException) {
            return 0;
        }
    }

    /** @param 'outbox'|'received_messages' $table */
    private function count(string $table): int
    {
        $count = $this->pdo->query("SELECT COUNT(*) FROM $table");

        return $count === false ? 0 : (int) $count->fetchColumn();
    }
}
