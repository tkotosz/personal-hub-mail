<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\EstimateConversations\Data\EstimateQuery;
use App\Application\EstimateConversations\EstimateConversations;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the EstimateConversations use case (features/estimate_conversations.feature). */
final class EstimateConversationsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner estimates :search')]
    public function theOwnerEstimates(string $search): void
    {
        $this->lastResult->value = $this->pipelines->run(EstimateConversations::class, new EstimateQuery($search, []));
    }

    #[Then('the estimate is :count')]
    public function theEstimateIs(int $count): void
    {
        Assert::same($this->lastResult->value, $count);
    }
}
