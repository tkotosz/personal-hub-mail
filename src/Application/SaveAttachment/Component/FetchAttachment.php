<?php

declare(strict_types=1);

namespace App\Application\SaveAttachment\Component;

use App\Application\SaveAttachment\Data\AttachmentToSave;
use App\Application\SaveAttachment\Data\FetchedAttachment;
use App\Domain\AttachmentContent;
use App\Domain\AttachmentNotFound;
use App\Domain\Gmail;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;

/** The attachment read from Gmail. Gmail being down throws. */
final readonly class FetchAttachment
{
    public function __construct(private Gmail $gmail)
    {
    }

    public function __invoke(
        AttachmentToSave $command,
    ): FetchedAttachment|MessageNotFound|AttachmentNotFound|NotConnected {
        $content = $this->gmail->attachment($command->messageId, $command->name);

        return $content instanceof AttachmentContent ? new FetchedAttachment($command->messageId, $content) : $content;
    }
}
