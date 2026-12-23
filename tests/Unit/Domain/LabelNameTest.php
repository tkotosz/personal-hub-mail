<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidLabelName;
use App\Domain\LabelName;
use PHPUnit\Framework\TestCase;

final class LabelNameTest extends TestCase
{
    public function testItHasUpTo225Characters(): void
    {
        self::assertInstanceOf(LabelName::class, LabelName::from(str_repeat('é', 225)));
        self::assertInstanceOf(InvalidLabelName::class, LabelName::from(str_repeat('é', 226)));
    }

    public function testSpacesAroundItDoNotCount(): void
    {
        $name = LabelName::from(' Bills/2026 ');

        self::assertInstanceOf(LabelName::class, $name);
        self::assertSame('Bills/2026', $name->asString());
        self::assertEquals($name, LabelName::from('Bills/2026'));
    }
}
