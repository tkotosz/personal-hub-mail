<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\UpdateMessage\Data\MessageUpdate;
use App\Application\UpdateMessage\UpdateMessage;
use App\Domain\InvalidChange;
use App\Domain\LabelNotFound;
use App\Domain\UpdatedMessage;
use App\Tests\Doubles\StandInGmail;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the UpdateMessage use case (features/update_message.feature). */
final class UpdateMessageContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly StandInGmail $gmail,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the label :name exists')]
    public function theLabelExists(string $name): void
    {
        $this->gmail->userLabels[] = $name;
    }

    #[When('the owner archives :id and marks it read')]
    public function theOwnerArchivesAndMarksItRead(string $id): void
    {
        $this->update(new MessageUpdate($id, inbox: false, read: true));
    }

    #[Given('the owner archived :id and marked it read')]
    public function theOwnerArchivedAndMarkedItRead(string $id): void
    {
        $this->theOwnerArchivesAndMarksItRead($id);
        Assert::isInstanceOf($this->lastResult->value, UpdatedMessage::class);
    }

    #[When('the owner moves :id back to the inbox and marks it unread')]
    public function theOwnerMovesItBackAndMarksItUnread(string $id): void
    {
        $this->update(new MessageUpdate($id, inbox: true, read: false));
    }

    #[When('the owner changes :id with:')]
    public function theOwnerChangesWith(string $id, TableNode $table): void
    {
        $change = MailboxContext::rows($table);
        $inbox = $change['inbox'] ?? '';
        $read = $change['read'] ?? '';
        $this->update(new MessageUpdate(
            $id,
            $inbox === '' ? null : $inbox === 'true',
            $read === '' ? null : $read === 'true',
            MailboxContext::list($change['addLabels'] ?? ''),
            MailboxContext::list($change['removeLabels'] ?? ''),
        ));
    }

    #[Then('the labels of :id are :labels')]
    public function theLabelsOfAre(string $id, string $labels): void
    {
        Assert::same($this->gmail->labelsOf($id), $labels);
    }

    #[Then('the labels given are :labels')]
    public function theLabelsGivenAre(string $labels): void
    {
        $updated = $this->lastResult->value;
        Assert::isInstanceOf($updated, UpdatedMessage::class);
        Assert::same($updated->labels, MailboxContext::list($labels));
    }

    #[Then('the label :name is not found')]
    public function theLabelIsNotFound(string $name): void
    {
        Assert::eq($this->lastResult->value, new LabelNotFound($name));
    }

    #[Then('the change is refused for :field')]
    public function theChangeIsRefusedFor(string $field): void
    {
        $refused = $this->lastResult->value;
        Assert::isInstanceOf($refused, InvalidChange::class);
        Assert::same($refused->field ?? 'the change', $field);
    }

    private function update(MessageUpdate $update): void
    {
        $this->lastResult->value = $this->pipelines->run(UpdateMessage::class, $update);
    }
}
