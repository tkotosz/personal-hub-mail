<?php

declare(strict_types=1);

namespace App\Application\SaveAttachment;

use App\Application\SaveAttachment\Component\FetchAttachment;
use App\Application\SaveAttachment\Component\KeepAttachment;
use App\Application\SaveAttachment\Data\AttachmentToSave;
use App\Domain\AttachmentNotFound;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;
use App\Domain\SavedFile;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case that puts an attachment into the hub's files: read from Gmail, written to
 * `mail/attachments/<yyyy-mm of receipt>/<message id>/<name>`. Saving the same attachment again
 * gives the same file.
 */
final readonly class SaveAttachment
{
    /** @return Pipeline<AttachmentToSave, SavedFile, MessageNotFound|AttachmentNotFound|NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AttachmentToSave::class, 'Save attachment')
            ->pipe(FetchAttachment::class)
            ->pipe(KeepAttachment::class);
    }
}
