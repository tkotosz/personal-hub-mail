<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SaveAttachment\Data\AttachmentToSave;
use App\Application\SaveAttachment\SaveAttachment;
use App\Domain\AttachmentNotFound;
use App\Domain\SavedFile;
use App\Tests\Doubles\StandInFiles;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the SaveAttachment use case (features/save_attachment.feature). */
final class SaveAttachmentContext implements Context
{
    private ?SavedFile $first = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly StandInFiles $files,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner saves the attachment :name of :id')]
    public function theOwnerSavesTheAttachment(string $name, string $id): void
    {
        $this->lastResult->value = $this->pipelines->run(SaveAttachment::class, new AttachmentToSave($id, $name));
    }

    #[Given('the owner saved the attachment :name of :id')]
    public function theOwnerSavedTheAttachment(string $name, string $id): void
    {
        $this->theOwnerSavesTheAttachment($name, $id);
        $saved = $this->lastResult->value;
        Assert::isInstanceOf($saved, SavedFile::class);
        $this->first = $saved;
    }

    #[Then('the file :path holds the attachment')]
    public function theFileHoldsTheAttachment(string $path): void
    {
        $saved = $this->lastResult->value;
        Assert::isInstanceOf($saved, SavedFile::class);
        Assert::same($saved->path, $path);
        Assert::same($this->files->files[$path]->bytes ?? null, '%PDF ' . basename($path));
    }

    #[Then('the same file is given')]
    public function theSameFileIsGiven(): void
    {
        Assert::eq($this->lastResult->value, $this->first);
    }

    #[Then("mail's folder holds :count file(s)")]
    public function mailsFolderHoldsFiles(int $count): void
    {
        Assert::count($this->files->files, $count);
    }

    #[Then('the attachment is not found')]
    public function theAttachmentIsNotFound(): void
    {
        Assert::isInstanceOf($this->lastResult->value, AttachmentNotFound::class);
    }
}
