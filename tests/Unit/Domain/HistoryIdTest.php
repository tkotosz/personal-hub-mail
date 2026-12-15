<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\HistoryId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HistoryIdTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function texts(): iterable
    {
        yield 'a number' => ['123', '123'];
        yield 'leading zeros dropped' => ['007', '7'];
        yield 'zero' => ['0', '0'];
        yield '20 digits, the most a uint64 has' => ['18446744073709551615', '18446744073709551615'];
        yield '21 digits' => ['184467440737095516150', null];
        yield 'empty' => ['', null];
        yield 'a sign' => ['-1', null];
        yield 'a space' => [' 1', null];
        yield 'a decimal' => ['1.5', null];
    }

    #[DataProvider('texts')]
    public function testOnlyAnUnsignedNumberIsAHistoryId(string $text, ?string $digits): void
    {
        self::assertSame($digits, HistoryId::from($text)?->asString());
    }

    public function testLaterIsCountedNotSorted(): void
    {
        $nine = HistoryId::from('9');
        $ten = HistoryId::from('10');
        self::assertNotNull($nine);
        self::assertNotNull($ten);

        self::assertTrue($ten->isAfter($nine));
        self::assertFalse($nine->isAfter($ten));
        self::assertFalse($ten->isAfter($ten));
        self::assertTrue($ten->equals(HistoryId::from('010') ?? $nine));
    }
}
