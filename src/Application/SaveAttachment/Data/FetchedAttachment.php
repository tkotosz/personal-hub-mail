<?php

declare(strict_types=1);

namespace App\Application\SaveAttachment\Data;

use App\Domain\AttachmentContent;
use Tkotosz\NoThrow\NoThrow;

/** An attachment read from Gmail, with its message's id. */
final readonly class FetchedAttachment
{
    #[NoThrow]
    public function __construct(public string $messageId, public AttachmentContent $content)
    {
    }
}
