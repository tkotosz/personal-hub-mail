<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use App\Domain\NotConnected;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Psr\Clock\ClockInterface;

/**
 * The access token of the Gmail connection granted to mail (personal-hub's connections service,
 * provider `gmail`), kept in memory from one request to the next: asking for it takes longer than
 * many a Gmail call. As personal-hub's contract/connections.md has it: in memory only, at most 5
 * minutes and never past its expiry, so a revoked grant takes effect within 5 minutes.
 */
final readonly class GmailToken
{
    public const string PROVIDER = 'gmail';
    private const string KEY = 'gmail.access-token';

    public function __construct(
        private Connections $connections,
        private SharedMemory $memory,
        private ClockInterface $clock,
    ) {
    }

    /** The token, or NotConnected with connections' reason; connections not answering throws. */
    public function get(): string|NotConnected
    {
        $kept = $this->memory->get(self::KEY);
        if ($kept !== null) {
            return $kept;
        }
        try {
            $credential = $this->connections->credential(self::PROVIDER);
        } catch (NoCredential $missing) {
            return new NotConnected($missing->reason);
        } catch (ConnectionsUnavailable $exception) {
            throw new GmailDown('connections did not answer for Gmail', 0, $exception);
        }
        if ($credential->accessToken === null) {
            return new NotConnected('not_connected');
        }
        $left = $credential->expiresAt === null
            ? Connections::KEEP_SECONDS
            : $credential->expiresAt->getTimestamp() - $this->clock->now()->getTimestamp();
        $this->memory->keep(self::KEY, $credential->accessToken, min(Connections::KEEP_SECONDS, $left));

        return $credential->accessToken;
    }

    /** After Gmail refused it: asked for anew next time. */
    public function forget(): void
    {
        $this->memory->forget(self::KEY);
        $this->connections->forget(self::PROVIDER);
    }
}
