<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A message the history says was added, with the labels it had then. */
final readonly class AddedMessage
{
    /**
     * @param non-empty-string $id Gmail's message id
     * @param list<string> $labelIds
     */
    #[NoThrow]
    public function __construct(public string $id, public array $labelIds)
    {
    }

    #[NoThrow]
    public function isNewMail(): bool
    {
        return NewMail::is($this->labelIds);
    }
}
