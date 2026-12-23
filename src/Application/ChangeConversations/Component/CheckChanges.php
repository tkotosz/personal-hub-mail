<?php

declare(strict_types=1);

namespace App\Application\ChangeConversations\Component;

use App\Application\ChangeConversations\Data\CheckedChanges;
use App\Application\ChangeConversations\Data\ConversationsToChange;
use App\Domain\ConversationChange;
use App\Domain\InvalidChange;

/** Every change checked before any is made: 1 to 50 of them, each conversation once. */
final readonly class CheckChanges
{
    private const int MOST = 50;

    public function __invoke(ConversationsToChange $asked): CheckedChanges|InvalidChange
    {
        if ($asked->changes === [] || count($asked->changes) > self::MOST) {
            return new InvalidChange('changes', 'Give 1 to 50 changes.');
        }
        $changes = [];
        foreach ($asked->changes as $one) {
            $change = ConversationChange::from(
                $one->conversationId,
                $one->addLabelIds,
                $one->removeLabelIds,
                $one->trash,
            );
            if ($change instanceof InvalidChange) {
                return $change;
            }
            if (isset($changes[$one->conversationId])) {
                return new InvalidChange('changes', 'A conversation is named twice.');
            }
            $changes[$one->conversationId] = $change;
        }

        return new CheckedChanges(array_values($changes));
    }
}
