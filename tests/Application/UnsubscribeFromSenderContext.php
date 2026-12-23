<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\UnsubscribeFromSender\Data\SenderToLeave;
use App\Application\UnsubscribeFromSender\UnsubscribeFromSender;
use App\Domain\NoOneRequestWayOut;
use App\Domain\SenderAnswer;
use App\Domain\Unsubscribe;
use App\Domain\UnsubscribeWay;
use App\Tests\Doubles\StandInConversations;
use App\Tests\Doubles\StandInSenders;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the UnsubscribeFromSender use case (features/unsubscribe_from_sender.feature). */
final class UnsubscribeFromSenderContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LastResult $lastResult,
        private readonly StandInConversations $conversations,
        private readonly StandInSenders $senders,
    ) {
    }

    #[Given('a conversation :id that offers :way at :address')]
    public function aConversationThatOffers(string $id, string $way, string $address): void
    {
        $unsubscribe = new Unsubscribe(UnsubscribeWay::from($way), $address);
        $this->conversations->arrive($id, 'News', ['INBOX'], $unsubscribe);
    }

    #[Given('the sender will say :answer')]
    public function theSenderWillSay(string $answer): void
    {
        $this->senders->answer = SenderAnswer::from($answer);
    }

    #[When('the owner unsubscribes from :id')]
    public function theOwnerUnsubscribesFrom(string $id): void
    {
        $this->lastResult->value = $this->pipelines->run(UnsubscribeFromSender::class, new SenderToLeave($id));
    }

    #[Then('the sender was asked at :address')]
    public function theSenderWasAskedAt(string $address): void
    {
        Assert::same($this->senders->asked, [$address]);
    }

    #[Then('the sender said :answer')]
    public function theSenderSaid(string $answer): void
    {
        Assert::same($this->lastResult->value, SenderAnswer::from($answer));
    }

    #[Then('it cannot be done with one request')]
    public function itCannotBeDone(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NoOneRequestWayOut::class);
    }

    #[Then('no sender was asked')]
    public function noSenderWasAsked(): void
    {
        Assert::same($this->senders->asked, []);
    }
}
