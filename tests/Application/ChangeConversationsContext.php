<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeConversations\ChangeConversations;
use App\Application\ChangeConversations\Data\AskedChange;
use App\Application\ChangeConversations\Data\ConversationsToChange;
use App\Domain\ChangedConversations;
use App\Domain\InvalidChange;
use App\Tests\Doubles\StandInConversations;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ChangeConversations use case (features/change_conversations.feature). */
final class ChangeConversationsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LastResult $lastResult,
        private readonly StandInConversations $conversations,
    ) {
    }

    #[Given('Gmail refuses to change :id')]
    public function gmailRefusesToChange(string $id): void
    {
        $this->conversations->refused[] = $id;
    }

    #[When('the owner takes :labels from :ids')]
    public function theOwnerTakes(string $labels, string $ids): void
    {
        $this->theOwnerAddsAndTakes('', $labels, $ids);
    }

    #[When('the owner adds :labels to :ids')]
    public function theOwnerAdds(string $labels, string $ids): void
    {
        $this->theOwnerAddsAndTakes($labels, '', $ids);
    }

    #[When('the owner adds :added to and takes :taken from :ids')]
    public function theOwnerAddsAndTakes(string $added, string $taken, string $ids): void
    {
        $this->change(array_map(static fn (string $id): AskedChange => new AskedChange(
            $id,
            MailboxContext::list($added),
            MailboxContext::list($taken),
        ), MailboxContext::list($ids)));
    }

    #[When('the owner takes :label from every conversation')]
    public function theOwnerTakesFromEvery(string $label): void
    {
        $this->theOwnerTakes($label, implode(',', array_keys($this->conversations->all)));
    }

    #[When('the owner moves :id to the trash')]
    public function theOwnerMovesToTheTrash(string $id): void
    {
        $this->change([new AskedChange($id, trash: true)]);
    }

    #[When('the owner takes :id out of the trash')]
    public function theOwnerTakesOutOfTheTrash(string $id): void
    {
        $this->change([new AskedChange($id, trash: false)]);
    }

    #[Then(':id is labelled :labels')]
    public function isLabelled(string $id, string $labels): void
    {
        Assert::same($this->conversations->all[$id]->labelIds ?? null, MailboxContext::list($labels));
    }

    #[Then('the trash holds :ids')]
    public function theTrashHolds(string $ids): void
    {
        Assert::same($this->conversations->trash, MailboxContext::list($ids));
    }

    #[Then(':ids could not be changed')]
    public function couldNotBeChanged(string $ids): void
    {
        $changed = $this->lastResult->value;
        Assert::isInstanceOf($changed, ChangedConversations::class);
        Assert::same($changed->failedIds, MailboxContext::list($ids));
    }

    #[Then('the change of conversations is refused')]
    public function theChangeIsRefused(): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidChange::class);
    }

    /** @param list<AskedChange> $changes */
    private function change(array $changes): void
    {
        $this->lastResult->value = $this->pipelines->run(
            ChangeConversations::class,
            new ConversationsToChange($changes),
        );
    }
}
