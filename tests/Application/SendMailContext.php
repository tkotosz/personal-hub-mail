<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SendMail\Data\MailToSend;
use App\Application\SendMail\SendMail;
use App\Domain\FileContent;
use App\Domain\FileNotFound;
use App\Domain\InvalidMail;
use App\Domain\SentMail;
use App\Tests\Doubles\StandInFiles;
use App\Tests\Doubles\StandInGmail;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the SendMail use case (features/send_mail.feature). */
final class SendMailContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly StandInGmail $gmail,
        private readonly StandInFiles $files,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given("mail's folder holds :path")]
    public function mailsFolderHolds(string $path): void
    {
        $this->files->put($path, '%PDF statement');
    }

    #[Given('the hub holds :path')]
    public function theHubHolds(string $path): void
    {
        $this->files->put($path, '%PDF statement');
    }

    #[When('the owner sends :text to :to with the subject :subject')]
    public function theOwnerSends(string $text, string $to, string $subject): void
    {
        $this->send(new MailToSend($to === '' ? [] : [$to], $subject, $text));
    }

    #[When('the owner sends :text to :to with the subject :subject and the file :path')]
    public function theOwnerSendsWithTheFile(string $text, string $to, string $subject, string $path): void
    {
        $this->send(new MailToSend([$to], $subject, $text, [$path]));
    }

    #[When('the owner sends mail with a subject of :length characters')]
    public function theOwnerSendsMailWithASubjectOf(int $length): void
    {
        $this->send(new MailToSend(['bea@example.org'], str_repeat('a', $length), 'Hi'));
    }

    #[Then('mail was sent to :to with the subject :subject')]
    public function mailWasSentTo(string $to, string $subject): void
    {
        Assert::isInstanceOf($this->lastResult->value, SentMail::class);
        Assert::count($this->gmail->sent, 1);
        Assert::same($this->gmail->sent[0]->to[0]->asString(), $to);
        Assert::same($this->gmail->sent[0]->subject, $subject);
    }

    #[Then('mail was sent with the attachment :name')]
    public function mailWasSentWithTheAttachment(string $name): void
    {
        Assert::count($this->gmail->sent, 1);
        Assert::same(
            array_map(static fn (FileContent $f): string => $f->name, $this->gmail->sent[0]->attachments),
            [$name],
        );
    }

    #[Then('the mail is refused because of the :part')]
    public function theMailIsRefusedBecauseOfThe(string $part): void
    {
        $refused = $this->lastResult->value;
        Assert::isInstanceOf($refused, InvalidMail::class);
        Assert::same($refused->field, $part);
    }

    #[Then('no mail was sent')]
    public function noMailWasSent(): void
    {
        Assert::same($this->gmail->sent, []);
    }

    #[Then('the file to attach is not found')]
    public function theFileToAttachIsNotFound(): void
    {
        Assert::isInstanceOf($this->lastResult->value, FileNotFound::class);
    }

    private function send(MailToSend $mail): void
    {
        $this->lastResult->value = $this->pipelines->run(SendMail::class, $mail);
    }
}
