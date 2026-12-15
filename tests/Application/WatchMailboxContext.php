<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\WatchMailbox\Data\WatchRequest;
use App\Application\WatchMailbox\Data\Watched;
use App\Application\WatchMailbox\WatchMailbox;
use App\Infrastructure\InMemory\InMemoryMailbox;
use App\Tests\Doubles\SettableClock;
use App\Tests\Doubles\StandInGmail;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the WatchMailbox use case (features/watch_mailbox.feature). */
final class WatchMailboxContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly StandInGmail $gmail,
        private readonly InMemoryMailbox $mailbox,
        private readonly SettableClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the hub starts watching the mailbox')]
    public function theHubStartsWatchingTheMailbox(): void
    {
        $this->lastResult->value = $this->pipelines->run(WatchMailbox::class, new WatchRequest(false));
    }

    #[When('the worker renews the watch when it is due')]
    public function theWorkerRenewsTheWatchWhenItIsDue(): void
    {
        $this->lastResult->value = $this->pipelines->run(WatchMailbox::class, new WatchRequest(true));
    }

    #[Given('the worker renewed the watch when it was due')]
    public function theWorkerRenewedTheWatchWhenItWasDue(): void
    {
        $this->theWorkerRenewsTheWatchWhenItIsDue();
    }

    #[Then('the watch ends in 7 days')]
    public function theWatchEndsIn7Days(): void
    {
        $watched = $this->lastResult->value;
        Assert::isInstanceOf($watched, Watched::class);
        $expected = $this->clock->now()->modify('+7 days');
        Assert::eq($watched->expiresAt, $expected);
        Assert::eq($this->mailbox->current()->watchExpiresAt, $expected);
    }

    #[Then('Gmail was asked for :count watch(es)')]
    public function gmailWasAskedForWatches(int $count): void
    {
        Assert::same($this->gmail->watches, $count);
    }
}
