<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\ConversationNotFound;
use App\Domain\Label;
use App\Tests\Doubles\StandInConversations;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** Steps the features about conversations share: the conversations and labels there are. */
final class ConversationsContext implements Context
{
    public function __construct(
        private readonly StandInConversations $conversations,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('these conversations, oldest first:')]
    public function theseConversations(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $this->conversations->arrive(
                $row['id'] ?? '',
                $row['subject'] ?? '',
                MailboxContext::list($row['labels'] ?? ''),
            );
        }
    }

    #[Given(':count newer conversations')]
    public function newerConversations(int $count): void
    {
        for ($i = 1; $i <= $count; ++$i) {
            $this->conversations->arrive("newer-$i", "News $i", ['INBOX']);
        }
    }

    #[Given('the owner made the labels :names')]
    public function theOwnerMadeTheLabels(string $names): void
    {
        foreach (MailboxContext::list($names) as $i => $name) {
            $this->conversations->made[] = new Label("Label_$i", $name);
        }
    }

    #[Then('the conversation is not found')]
    public function theConversationIsNotFound(): void
    {
        Assert::isInstanceOf($this->lastResult->value, ConversationNotFound::class);
    }
}
