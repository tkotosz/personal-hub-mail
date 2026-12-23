<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\ShowStatus\ReadModel\RecentMessages;
use App\Domain\Announcements;
use App\Domain\Conversations;
use App\Domain\Files;
use App\Domain\Gmail;
use App\Domain\MailboxState;
use App\Domain\PushSender;
use App\Domain\ReceivedMessages;
use App\Domain\Senders;
use App\Infrastructure\InMemory\InMemoryAnnouncements;
use App\Infrastructure\InMemory\InMemoryMailbox;
use App\Infrastructure\InMemory\InMemoryReceivedMessages;
use App\Tests\Doubles\SettableClock;
use App\Tests\Doubles\StandInConversations;
use App\Tests\Doubles\StandInFiles;
use App\Tests\Doubles\StandInGmail;
use App\Tests\Doubles\StandInPushSender;
use App\Tests\Doubles\StandInSenders;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * stores in place of PostgreSQL, stand-ins for Gmail, the files service and Google's signature
 * check, a clock the tests move, and an SQLite database in memory with the tables health and
 * metrics read: what the application tests (Behat calls `create()` for each scenario, behat.php),
 * the port tests and the end-to-end tests run on. No broker: nothing here sends or takes events.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $clock = new SettableClock();
        $mailbox = new InMemoryMailbox();
        $received = new InMemoryReceivedMessages();
        $announcements = new InMemoryAnnouncements();
        $gmail = new StandInGmail($clock);
        $conversations = new StandInConversations($gmail);
        $senders = new StandInSenders();
        $files = new StandInFiles();

        return Kernel::boot(dirname(__DIR__), [
            SettableClock::class => $clock,
            ClockInterface::class => $clock,
            InMemoryMailbox::class => $mailbox,
            MailboxState::class => $mailbox,
            InMemoryReceivedMessages::class => $received,
            ReceivedMessages::class => $received,
            RecentMessages::class => $received,
            InMemoryAnnouncements::class => $announcements,
            Announcements::class => $announcements,
            StandInGmail::class => $gmail,
            Gmail::class => $gmail,
            StandInConversations::class => $conversations,
            Conversations::class => $conversations,
            StandInSenders::class => $senders,
            Senders::class => $senders,
            StandInFiles::class => $files,
            Files::class => $files,
            PushSender::class => new StandInPushSender(),
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the health and metrics endpoints read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE mailbox (id INTEGER PRIMARY KEY, watch_expires_at TEXT)');
        $pdo->exec('CREATE TABLE received_messages (id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE outbox (id TEXT PRIMARY KEY)');

        return $pdo;
    }
}
