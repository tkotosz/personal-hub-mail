<?php

declare(strict_types=1);

namespace App\Application\CreateLabel\Component;

use App\Application\CreateLabel\Data\LabelToCreate;
use App\Domain\InvalidLabelName;
use App\Domain\LabelName;

/** The name checked (`LabelName` says what it allows). */
final readonly class CheckName
{
    public function __invoke(LabelToCreate $label): LabelName|InvalidLabelName
    {
        return LabelName::from($label->name);
    }
}
