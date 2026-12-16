<?php

declare(strict_types=1);

namespace App\Application\UpdateMessage\Component;

use App\Application\UpdateMessage\Data\CheckedUpdate;
use App\Application\UpdateMessage\Data\MessageUpdate;
use App\Domain\InvalidChange;
use App\Domain\LabelChange;
use Tkotosz\NoThrow\NoThrow;

/** The change asked for made a change of labels (`LabelChange` says what it allows). */
final readonly class CheckChange
{
    #[NoThrow]
    public function __invoke(MessageUpdate $update): CheckedUpdate|InvalidChange
    {
        $change = LabelChange::from($update->inbox, $update->read, $update->addLabels, $update->removeLabels);

        return $change instanceof LabelChange ? new CheckedUpdate($update->messageId, $change) : $change;
    }
}
