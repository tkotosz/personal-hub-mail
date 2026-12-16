<?php

declare(strict_types=1);

namespace App\Application\UpdateMessage;

use App\Application\UpdateMessage\Component\ChangeLabels;
use App\Application\UpdateMessage\Component\CheckChange;
use App\Application\UpdateMessage\Data\MessageUpdate;
use App\Domain\InvalidChange;
use App\Domain\LabelNotFound;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;
use App\Domain\UpdatedMessage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case that changes one message in the owner's Gmail: archives it or moves it back to the
 * inbox, marks it read or unread, adds or takes away labels by name. Everything it does can be
 * undone in Gmail; it never trashes or deletes.
 */
final readonly class UpdateMessage
{
    /**
     * @return Pipeline<
     *     MessageUpdate,
     *     UpdatedMessage,
     *     InvalidChange|MessageNotFound|LabelNotFound|NotConnected|BrokenPipe
     * >
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MessageUpdate::class, 'Update message')
            ->pipe(CheckChange::class)
            ->pipe(ChangeLabels::class);
    }
}
