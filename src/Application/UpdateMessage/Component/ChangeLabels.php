<?php

declare(strict_types=1);

namespace App\Application\UpdateMessage\Component;

use App\Application\UpdateMessage\Data\CheckedUpdate;
use App\Domain\Gmail;
use App\Domain\LabelNotFound;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;
use App\Domain\UpdatedMessage;

/** The message's labels changed in Gmail. Gmail being down throws. */
final readonly class ChangeLabels
{
    public function __construct(private Gmail $gmail)
    {
    }

    public function __invoke(CheckedUpdate $update): UpdatedMessage|MessageNotFound|LabelNotFound|NotConnected
    {
        return $this->gmail->update($update->messageId, $update->change);
    }
}
