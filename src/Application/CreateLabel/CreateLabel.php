<?php

declare(strict_types=1);

namespace App\Application\CreateLabel;

use App\Application\CreateLabel\Component\CheckName;
use App\Application\CreateLabel\Component\MakeLabel;
use App\Application\CreateLabel\Data\LabelToCreate;
use App\Domain\InvalidLabelName;
use App\Domain\Label;
use App\Domain\LabelExists;
use App\Domain\NotConnected;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that makes a label, for the owner to sort mail with. */
final readonly class CreateLabel
{
    /** @return Pipeline<LabelToCreate, Label, InvalidLabelName|LabelExists|NotConnected|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LabelToCreate::class, 'Create label')
            ->pipe(CheckName::class)
            ->pipe(MakeLabel::class);
    }
}
