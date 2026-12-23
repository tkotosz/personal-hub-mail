<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CountLabel\CountLabel;
use App\Application\CountLabel\Data\LabelQuery;
use App\Domain\LabelCount;
use App\Domain\LabelNotFound;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the CountLabel use case (features/count_label.feature). */
final class CountLabelContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner counts :label')]
    public function theOwnerCounts(string $label): void
    {
        $this->lastResult->value = $this->pipelines->run(CountLabel::class, new LabelQuery($label));
    }

    #[Then('there are :count conversations, :unread of them unread')]
    public function thereAre(int $count, int $unread): void
    {
        Assert::eq($this->lastResult->value, new LabelCount($count, $unread));
    }

    #[Then('there is no such label')]
    public function thereIsNoSuchLabel(): void
    {
        Assert::isInstanceOf($this->lastResult->value, LabelNotFound::class);
    }
}
