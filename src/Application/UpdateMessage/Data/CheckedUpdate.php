<?php

declare(strict_types=1);

namespace App\Application\UpdateMessage\Data;

use App\Domain\LabelChange;
use Tkotosz\NoThrow\NoThrow;

/** The command checked: the message and the change of its labels. */
final readonly class CheckedUpdate
{
    #[NoThrow]
    public function __construct(public string $messageId, public LabelChange $change)
    {
    }
}
