<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\GetConversation\Data\ConversationQuery;
use App\Application\GetConversation\GetConversation;
use App\Domain\FullConversation;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the GetConversation use case (features/get_conversation.feature). */
final class GetConversationContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner reads the conversation :id')]
    public function theOwnerReadsTheConversation(string $id): void
    {
        $this->lastResult->value = $this->pipelines->run(GetConversation::class, new ConversationQuery($id));
    }

    #[Then('it is about :subject and has :count message')]
    public function itIsAbout(string $subject, int $count): void
    {
        $conversation = $this->lastResult->value;
        Assert::isInstanceOf($conversation, FullConversation::class);
        Assert::same($conversation->subject, $subject);
        Assert::count($conversation->messages, $count);
    }
}
