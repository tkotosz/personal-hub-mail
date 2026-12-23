<?php

declare(strict_types=1);

namespace App\Application\CreateLabel\Data;

use Tkotosz\NoThrow\NoThrow;

/** The command: the name of the new label. */
final readonly class LabelToCreate
{
    #[NoThrow]
    public function __construct(public string $name)
    {
    }
}
