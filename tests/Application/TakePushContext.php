<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\TakePush\Data\PushReceived;
use App\Application\TakePush\Data\Taken;
use App\Application\TakePush\Error\NoNotification;
use App\Application\TakePush\Error\NotFromGmail;
use App\Application\TakePush\TakePush;
use App\Infrastructure\InMemory\InMemoryMailbox;
use App\Tests\Doubles\SettableClock;
use App\Tests\Doubles\StandInGmail;
use App\Tests\Doubles\StandInPushSender;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the TakePush use case (features/take_push.feature). */
final class TakePushContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly StandInGmail $gmail,
        private readonly InMemoryMailbox $mailbox,
        private readonly SettableClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('someone else announces the change')]
    public function someoneElseAnnouncesTheChange(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            TakePush::class,
            new PushReceived('Bearer forged', $this->gmail->point()->asString()),
        );
    }

    #[When('Gmail announces the point :point')]
    public function gmailAnnouncesThePoint(string $point): void
    {
        $this->lastResult->value = $this->pipelines->run(
            TakePush::class,
            new PushReceived(StandInPushSender::SIGNED, $point),
        );
    }

    #[When('Gmail sends a push without a point')]
    public function gmailSendsAPushWithoutAPoint(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            TakePush::class,
            new PushReceived(StandInPushSender::SIGNED, null),
        );
    }

    #[Then('the push is taken')]
    public function thePushIsTaken(): void
    {
        Assert::isInstanceOf($this->lastResult->value, Taken::class);
    }

    #[Then('the push is refused')]
    public function thePushIsRefused(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NotFromGmail::class);
    }

    #[Then('the push is dropped')]
    public function thePushIsDropped(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NoNotification::class);
    }

    #[Then('there is mail to read')]
    public function thereIsMailToRead(): void
    {
        Assert::true($this->mailbox->current()->wantsReading($this->clock->now()));
    }

    #[Then('there is no mail to read')]
    public function thereIsNoMailToRead(): void
    {
        Assert::false($this->mailbox->current()->wantsReading($this->clock->now()));
    }

    #[Then('the newest point announced is :point')]
    public function theNewestPointAnnouncedIs(string $point): void
    {
        Assert::same($this->mailbox->current()->notifiedHistoryId?->asString(), $point);
    }
}
