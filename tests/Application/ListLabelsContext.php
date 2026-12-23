<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListLabels\Data\LabelsQuery;
use App\Application\ListLabels\ListLabels;
use App\Domain\Label;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ListLabels use case (features/list_labels.feature). */
final class ListLabelsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner lists the labels')]
    public function theOwnerListsTheLabels(): void
    {
        $this->lastResult->value = $this->pipelines->run(ListLabels::class, new LabelsQuery());
    }

    #[Then('the labels listed are :names')]
    public function theLabelsListedAre(string $names): void
    {
        $labels = $this->lastResult->value;
        Assert::isArray($labels);
        Assert::allIsInstanceOf($labels, Label::class);
        Assert::same(array_column($labels, 'name'), MailboxContext::list($names));
    }
}
