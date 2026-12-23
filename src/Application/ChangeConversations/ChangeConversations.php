<?php

declare(strict_types=1);

namespace App\Application\ChangeConversations;

use App\Application\ChangeConversations\Component\CheckChanges;
use App\Application\ChangeConversations\Component\MakeChanges;
use App\Application\ChangeConversations\Data\ConversationsToChange;
use App\Domain\ChangedConversations;
use App\Domain\InvalidChange;
use App\Domain\NotConnected;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case that changes conversations as the owner sorts them: labels, archived, read, to the
 * trash or out of it. Everything it does can be undone.
 */
final readonly class ChangeConversations
{
    /** @return Pipeline<ConversationsToChange, ChangedConversations, InvalidChange|NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ConversationsToChange::class, 'Change conversations')
            ->pipe(CheckChanges::class)
            ->pipe(MakeChanges::class);
    }
}
