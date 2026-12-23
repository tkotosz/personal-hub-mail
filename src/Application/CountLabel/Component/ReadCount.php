<?php

declare(strict_types=1);

namespace App\Application\CountLabel\Component;

use App\Application\CountLabel\Data\LabelQuery;
use App\Domain\Conversations;
use App\Domain\LabelCount;
use App\Domain\LabelNotFound;
use App\Domain\NotConnected;

/** The label's own numbers. Gmail being down throws. */
final readonly class ReadCount
{
    public function __construct(private Conversations $conversations)
    {
    }

    public function __invoke(LabelQuery $query): LabelCount|LabelNotFound|NotConnected
    {
        return $this->conversations->count($query->labelId);
    }
}
