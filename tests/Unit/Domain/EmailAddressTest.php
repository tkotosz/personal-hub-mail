<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmailAddressTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function texts(): iterable
    {
        yield 'an address' => ['bea@example.org', 'bea@example.org'];
        yield 'spaces around it' => [' bea@example.org ', 'bea@example.org'];
        yield 'with a name' => ['Bea <bea@example.org>', null];
        yield 'two' => ['a@example.org, b@example.org', null];
        yield 'a header break' => ["bea@example.org\r\nBcc: x@example.org", null];
        yield 'no domain' => ['bea@', null];
        yield 'longer than 254' => [str_repeat('a', 64) . '@' . str_repeat('b', 186) . '.org', null];
    }

    #[DataProvider('texts')]
    public function testOnlyOneBareAddressIsOne(string $text, ?string $address): void
    {
        self::assertSame($address, EmailAddress::from($text)?->asString());
    }
}
