<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ForgetAnnounced\Data\Forgotten;
use App\Application\ForgetAnnounced\Data\PurgeRound;
use App\Application\ForgetAnnounced\ForgetAnnounced;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ForgetAnnounced use case (features/forget_announced.feature). */
final class ForgetAnnouncedContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the daily purge runs')]
    public function theDailyPurgeRuns(): void
    {
        $this->lastResult->value = $this->pipelines->run(ForgetAnnounced::class, new PurgeRound());
    }

    #[Then(':count message id(s) is/are forgotten')]
    public function messageIdsAreForgotten(int $count): void
    {
        $forgotten = $this->lastResult->value;
        Assert::isInstanceOf($forgotten, Forgotten::class);
        Assert::same($forgotten->count, $count);
    }
}
