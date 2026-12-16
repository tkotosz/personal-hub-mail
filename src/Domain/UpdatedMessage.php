<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A message whose labels were changed: its labels afterwards. */
final readonly class UpdatedMessage
{
    /** @param list<string> $labels label names (the system labels' names are their ids: INBOX, …) */
    #[NoThrow]
    public function __construct(public string $id, public array $labels)
    {
    }
}
