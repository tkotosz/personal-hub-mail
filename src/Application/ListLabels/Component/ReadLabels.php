<?php

declare(strict_types=1);

namespace App\Application\ListLabels\Component;

use App\Application\ListLabels\Data\LabelsQuery;
use App\Domain\Conversations;
use App\Domain\Label;
use App\Domain\NotConnected;

/** The labels by name. Gmail being down throws. */
final readonly class ReadLabels
{
    public function __construct(private Conversations $conversations)
    {
    }

    /** @return list<Label>|NotConnected */
    public function __invoke(LabelsQuery $query): array|NotConnected
    {
        return $this->conversations->labels();
    }
}
