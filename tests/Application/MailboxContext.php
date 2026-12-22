<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ReadNewMail\Data\ReadRound;
use App\Application\ReadNewMail\ReadNewMail;
use App\Application\TakePush\Data\PushReceived;
use App\Application\TakePush\TakePush;
use App\Application\WatchMailbox\Data\WatchRequest;
use App\Application\WatchMailbox\WatchMailbox;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;
use App\Infrastructure\InMemory\InMemoryAnnouncements;
use App\Infrastructure\InMemory\InMemoryMailbox;
use App\Infrastructure\InMemory\InMemoryReceivedMessages;
use App\Tests\Doubles\SettableClock;
use App\Tests\Doubles\StandInGmail;
use App\Tests\Doubles\StandInPushSender;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * Steps more than one feature uses: the mailbox and what arrives in it, the Gmail connection, time
 * passing, Gmail's announcements and the worker's reads, and what was announced.
 */
final class MailboxContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly StandInGmail $gmail,
        private readonly InMemoryMailbox $mailbox,
        private readonly InMemoryReceivedMessages $received,
        private readonly InMemoryAnnouncements $announcements,
        private readonly SettableClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Then('the hub is told :types')]
    public function theHubIsTold(string $types): void
    {
        Assert::same(implode(', ', array_column($this->announcements->made, 0)), $types);
    }

    #[Given('the hub watches the mailbox')]
    public function theHubWatchesTheMailbox(): void
    {
        $this->pipelines->run(WatchMailbox::class, new WatchRequest(false));
        $this->pipelines->run(ReadNewMail::class, new ReadRound());
    }

    #[Given('a message :id arrives')]
    public function aMessageArrives(string $id): void
    {
        $this->gmail->arrive($id, 'Ada <ada@example.org>', 'Hello', ['INBOX']);
    }

    #[Given('a message :id arrives labelled :labels')]
    public function aMessageArrivesLabelled(string $id, string $labels): void
    {
        $this->gmail->arrive($id, 'Ada <ada@example.org>', 'Hello', self::list($labels));
    }

    #[Given('a message :id arrives with the text :text')]
    public function aMessageArrivesWithTheText(string $id, string $text): void
    {
        $this->gmail->arrive($id, 'Ada <ada@example.org>', 'Hello', ['INBOX'], [], $text);
    }

    #[Given('a message :id arrives on :date with the attachment :name')]
    public function aMessageArrivesOnWithTheAttachment(string $id, string $date, string $name): void
    {
        $this->clock->set(new DateTimeImmutable("{$date}T09:30:00Z"));
        $this->gmail->arrive($id, 'Ada <ada@example.org>', 'Your bill', ['INBOX'], [$name => "%PDF $name"]);
    }

    #[Given('this message arrives:')]
    public function thisMessageArrives(TableNode $table): void
    {
        $message = self::rows($table);
        $attachment = $message['attachment'] ?? '';
        $this->gmail->arrive(
            $message['id'] ?? '',
            $message['from'] ?? '',
            $message['subject'] ?? '',
            self::list($message['labels'] ?? ''),
            $attachment === '' ? [] : [$attachment => "%PDF $attachment"],
            $message['text'] ?? '',
        );
    }

    #[When('a label changes')]
    public function aLabelChanges(): void
    {
        $this->gmail->changeSomething();
    }

    #[Given('the message :id is deleted for good')]
    public function theMessageIsDeletedForGood(string $id): void
    {
        $this->gmail->delete($id);
    }

    #[Given('Gmail no longer has the history since the last read')]
    public function gmailNoLongerHasTheHistory(): void
    {
        $this->gmail->historyKeptFrom = (int) $this->gmail->point()->asString() + 1;
    }

    #[Given('Gmail is not granted to mail')]
    public function gmailIsNotGrantedToMail(): void
    {
        $this->gmail->notConnected = 'not_granted';
    }

    #[When('the owner grants Gmail to mail')]
    public function theOwnerGrantsGmailToMail(): void
    {
        $this->gmail->notConnected = null;
    }

    #[Given('Gmail does not answer')]
    public function gmailDoesNotAnswer(): void
    {
        $this->gmail->down = true;
    }

    #[When('Gmail answers again')]
    public function gmailAnswersAgain(): void
    {
        $this->gmail->down = false;
    }

    #[When('a minute passes')]
    public function aMinutePasses(): void
    {
        $this->clock->later('PT1M');
    }

    #[When('an hour passes')]
    public function anHourPasses(): void
    {
        $this->clock->later('PT1H');
    }

    #[When('a day passes')]
    public function aDayPasses(): void
    {
        $this->clock->later('P1D');
    }

    #[When(':count minutes pass')]
    public function minutesPass(int $count): void
    {
        $this->clock->later("PT{$count}M");
    }

    #[When(':count hours pass')]
    public function hoursPass(int $count): void
    {
        $this->clock->later("PT{$count}H");
    }

    #[When(':count days pass')]
    public function daysPass(int $count): void
    {
        $this->clock->later("P{$count}D");
    }

    #[When('Gmail announces the change')]
    public function gmailAnnouncesTheChange(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            TakePush::class,
            new PushReceived(StandInPushSender::SIGNED, $this->gmail->point()->asString()),
        );
    }

    #[Given('Gmail announced the change')]
    public function gmailAnnouncedTheChange(): void
    {
        $this->gmailAnnouncesTheChange();
    }

    #[When('the worker reads new mail')]
    public function theWorkerReadsNewMail(): void
    {
        $this->lastResult->value = $this->pipelines->run(ReadNewMail::class, new ReadRound());
    }

    #[Given('the worker read new mail')]
    public function theWorkerReadNewMail(): void
    {
        $this->theWorkerReadsNewMail();
    }

    #[Then('the announcements are :ids')]
    public function theAnnouncementsAre(string $ids): void
    {
        Assert::same(array_column($this->received->announced, 'id'), self::list($ids));
    }

    #[Then('nothing is announced')]
    public function nothingIsAnnounced(): void
    {
        Assert::same($this->received->announced, []);
    }

    #[Then('the problem is :problem')]
    public function theProblemIs(string $problem): void
    {
        Assert::same($this->mailbox->current()->problem, $problem);
    }

    #[Then('there is no problem')]
    public function thereIsNoProblem(): void
    {
        Assert::null($this->mailbox->current()->problem);
    }

    #[Then('the gaps counted are :count')]
    public function theGapsCountedAre(int $count): void
    {
        Assert::same($this->mailbox->current()->gaps, $count);
    }

    #[Then('the message is not found')]
    public function theMessageIsNotFound(): void
    {
        Assert::isInstanceOf($this->lastResult->value, MessageNotFound::class);
    }

    #[Then('mail has no Gmail connection')]
    public function mailHasNoGmailConnection(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NotConnected::class);
    }

    /**
     * A table of two columns, names and values, as a map.
     *
     * @return array<string, string>
     */
    public static function rows(TableNode $table): array
    {
        $rows = [];
        foreach ($table->getRows() as $row) {
            $rows[$row[0] ?? ''] = $row[1] ?? '';
        }

        return $rows;
    }

    /** @return list<string> "a, b" as ["a", "b"] */
    public static function list(string $items): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $items)), static fn ($s) => $s !== ''));
    }
}
