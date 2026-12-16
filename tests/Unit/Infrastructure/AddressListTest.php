<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\Address;
use App\Infrastructure\Google\AddressList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddressListTest extends TestCase
{
    /** @return iterable<string, array{string, list<Address>}> */
    public static function headers(): iterable
    {
        yield 'an address' => ['ada@example.org', [new Address('ada@example.org')]];
        yield 'a name' => ['Ada <ada@example.org>', [new Address('ada@example.org', 'Ada')]];
        yield 'a quoted name with a comma' => [
            '"Lovelace, Ada" <ada@example.org>, bea@example.org',
            [new Address('ada@example.org', 'Lovelace, Ada'), new Address('bea@example.org')],
        ];
        yield 'an escaped quote' => ['"Ada \"A\" L" <ada@example.org>', [new Address('ada@example.org', 'Ada "A" L')]];
        yield 'an encoded word' => [
            '=?UTF-8?B?w4Fkw6Ft?= <adam@example.org>',
            [new Address('adam@example.org', 'Ádám')],
        ];
        yield 'a plain UTF-8 name' => [
            'Ádám Hódi <adam@example.org>',
            [new Address('adam@example.org', 'Ádám Hódi')],
        ];
        yield 'empty' => ['', []];
        yield 'no address' => ['undisclosed-recipients:;', []];
    }

    /** @param list<Address> $addresses */
    #[DataProvider('headers')]
    public function testAHeaderIsItsAddresses(string $header, array $addresses): void
    {
        self::assertEquals($addresses, AddressList::parse($header));
    }
}
