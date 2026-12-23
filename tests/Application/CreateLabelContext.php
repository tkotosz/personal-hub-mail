<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateLabel\CreateLabel;
use App\Application\CreateLabel\Data\LabelToCreate;
use App\Domain\InvalidLabelName;
use App\Domain\LabelExists;
use App\Tests\Doubles\StandInConversations;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the CreateLabel use case (features/create_label.feature). */
final class CreateLabelContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LastResult $lastResult,
        private readonly StandInConversations $conversations,
    ) {
    }

    #[When('the owner makes the label :name')]
    public function theOwnerMakesTheLabel(string $name): void
    {
        $this->lastResult->value = $this->pipelines->run(CreateLabel::class, new LabelToCreate($name));
    }

    #[Then('the label :name is there')]
    public function theLabelIsThere(string $name): void
    {
        Assert::same(array_column($this->conversations->made, 'name'), [$name]);
        Assert::same($this->lastResult->value, $this->conversations->made[0] ?? null);
    }

    #[Then('there is such a label already')]
    public function thereIsSuchALabelAlready(): void
    {
        Assert::isInstanceOf($this->lastResult->value, LabelExists::class);
    }

    #[Then('the name is refused')]
    public function theNameIsRefused(): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidLabelName::class);
    }
}
