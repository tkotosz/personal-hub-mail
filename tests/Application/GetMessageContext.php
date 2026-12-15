<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\GetMessage\Data\MessageQuery;
use App\Application\GetMessage\GetMessage;
use App\Domain\MailMessage;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the GetMessage use case (features/get_message.feature). */
final class GetMessageContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner reads the message :id')]
    public function theOwnerReadsTheMessage(string $id): void
    {
        $this->lastResult->value = $this->pipelines->run(GetMessage::class, new MessageQuery($id));
    }

    #[Then('its text is :text')]
    public function itsTextIs(string $text): void
    {
        $message = $this->lastResult->value;
        Assert::isInstanceOf($message, MailMessage::class);
        Assert::same($message->text, $text);
    }
}
