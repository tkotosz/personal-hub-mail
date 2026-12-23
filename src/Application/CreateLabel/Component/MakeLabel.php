<?php

declare(strict_types=1);

namespace App\Application\CreateLabel\Component;

use App\Domain\Conversations;
use App\Domain\Label;
use App\Domain\LabelExists;
use App\Domain\LabelName;
use App\Domain\NotConnected;

/** The label made in Gmail. Gmail being down throws. */
final readonly class MakeLabel
{
    public function __construct(private Conversations $conversations)
    {
    }

    public function __invoke(LabelName $name): Label|LabelExists|NotConnected
    {
        return $this->conversations->makeLabel($name);
    }
}
