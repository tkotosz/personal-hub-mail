<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListConversations\Data\ConversationsQuery;
use App\Application\ListConversations\ListConversations;
use App\Domain\Conversation;
use App\Domain\ConversationBatch;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ListConversations use case (features/list_conversations.feature). */
final class ListConversationsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner asks for :count conversations')]
    public function theOwnerAsksFor(int $count): void
    {
        $this->list(new ConversationsQuery('', [], [], $count));
    }

    #[When('the owner asks for :count conversations without :seen')]
    public function theOwnerAsksForWithout(int $count, string $seen): void
    {
        $this->list(new ConversationsQuery('', [], MailboxContext::list($seen), $count));
    }

    #[When('the owner searches :search among those labelled :labels')]
    public function theOwnerSearches(string $search, string $labels): void
    {
        $this->list(new ConversationsQuery($search, MailboxContext::list($labels), [], 10));
    }

    #[Then('the conversations are :ids')]
    public function theConversationsAre(string $ids): void
    {
        Assert::same(
            array_map(static fn (Conversation $c): string => $c->id, $this->batch()->conversations),
            MailboxContext::list($ids),
        );
    }

    #[Then(':count conversations are given')]
    public function conversationsAreGiven(int $count): void
    {
        Assert::count($this->batch()->conversations, $count);
    }

    #[Then('there are more conversations')]
    public function thereAreMore(): void
    {
        Assert::true($this->batch()->more);
    }

    #[Then('there are no more conversations')]
    public function thereAreNoMore(): void
    {
        Assert::false($this->batch()->more);
    }

    private function list(ConversationsQuery $query): void
    {
        $this->lastResult->value = $this->pipelines->run(ListConversations::class, $query);
    }

    private function batch(): ConversationBatch
    {
        $batch = $this->lastResult->value;
        Assert::isInstanceOf($batch, ConversationBatch::class);

        return $batch;
    }
}
