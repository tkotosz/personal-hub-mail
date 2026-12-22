<?php

declare(strict_types=1);

namespace App\Application\UpdateMessage\Component;

use App\Application\UpdateMessage\Data\CheckedUpdate;
use App\Domain\Announcements;
use App\Domain\Gmail;
use App\Domain\LabelNotFound;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;
use App\Domain\UpdatedMessage;

/** The message's labels changed in Gmail, and the hub told. Gmail being down throws. */
final readonly class ChangeLabels
{
    public function __construct(private Gmail $gmail, private Announcements $announcements)
    {
    }

    public function __invoke(CheckedUpdate $update): UpdatedMessage|MessageNotFound|LabelNotFound|NotConnected
    {
        $updated = $this->gmail->update($update->messageId, $update->change);
        if ($updated instanceof UpdatedMessage) {
            $this->announcements->changed($updated, $update->change);
        }

        return $updated;
    }
}
