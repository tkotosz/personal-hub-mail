<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No conversation with that id in the mailbox (deleted for good, or a wrong id). */
final readonly class ConversationNotFound implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
