<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ReadNewMail\Data\MailRead;
use App\Infrastructure\InMemory\InMemoryReceivedMessages;
use App\Tests\Doubles\StandInGmail;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Turnout\Pipeline\BrokenPipe;
use Webmozart\Assert\Assert;

use function Safe\json_encode;

/** The steps of the ReadNewMail use case (features/read_new_mail.feature); its When is shared (MailboxContext). */
final class ReadNewMailContext implements Context
{
    public function __construct(
        private readonly StandInGmail $gmail,
        private readonly InMemoryReceivedMessages $received,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Then('the announcement of :id says:')]
    public function theAnnouncementSays(string $id, TableNode $table): void
    {
        $announced = array_values(array_filter(
            $this->received->announced,
            static fn (array $a): bool => ($a['id'] ?? null) === $id,
        ));
        Assert::count($announced, 1);
        $data = $announced[0];
        $expected = MailboxContext::rows($table);
        $from = is_array($data['from'] ?? null) ? $data['from'] : [];
        $attachments = is_array($data['attachments'] ?? null) ? $data['attachments'] : [];
        Assert::same($from['address'] ?? null, $expected['from'] ?? null);
        Assert::same($from['name'] ?? null, $expected['sender name'] ?? null);
        Assert::same($data['subject'] ?? null, $expected['subject'] ?? null);
        Assert::same($data['labels'] ?? null, MailboxContext::list($expected['labels'] ?? ''));
        Assert::same(
            array_map(static fn (mixed $a): mixed => is_array($a) ? $a['name'] ?? null : null, $attachments),
            MailboxContext::list($expected['attachments'] ?? ''),
        );
    }

    #[Then('no announcement carries a body')]
    public function noAnnouncementCarriesABody(): void
    {
        Assert::notEmpty($this->received->announced);
        foreach ($this->received->announced as $data) {
            Assert::keyNotExists($data, 'text');
            Assert::keyNotExists($data, 'body');
            Assert::notContains(json_encode($data), 'Pay by Friday');
        }
    }

    #[Given("Gmail's answer for :id cannot be read")]
    public function gmailsAnswerCannotBeRead(string $id): void
    {
        $this->gmail->unreadable[] = $id;
    }

    #[Then(':id was skipped')]
    public function wasSkipped(string $id): void
    {
        $read = $this->lastResult->value;
        Assert::isInstanceOf($read, MailRead::class);
        Assert::same($read->skipped, [$id]);
    }

    #[Then('reading failed')]
    public function readingFailed(): void
    {
        Assert::isInstanceOf($this->lastResult->value, BrokenPipe::class);
    }
}
