<?php

declare(strict_types=1);

namespace App\Application\SaveAttachment\Data;

use Tkotosz\NoThrow\NoThrow;

/** The command: the attachment of a message, by the message's Gmail id and the attachment's name. */
final readonly class AttachmentToSave
{
    #[NoThrow]
    public function __construct(public string $messageId, public string $name)
    {
    }
}
