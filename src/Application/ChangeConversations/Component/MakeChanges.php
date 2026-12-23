<?php

declare(strict_types=1);

namespace App\Application\ChangeConversations\Component;

use App\Application\ChangeConversations\Data\CheckedChanges;
use App\Domain\ChangedConversations;
use App\Domain\Conversations;
use App\Domain\NotConnected;

/**
 * The conversations changed in Gmail. The hub is not told: this is the owner sorting mail, as in
 * Gmail itself, which tells the hub nothing either. Gmail being down throws.
 */
final readonly class MakeChanges
{
    public function __construct(private Conversations $conversations)
    {
    }

    public function __invoke(CheckedChanges $checked): ChangedConversations|NotConnected
    {
        return $this->conversations->change($checked->changes);
    }
}
