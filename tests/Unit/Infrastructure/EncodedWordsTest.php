<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Infrastructure\Google\EncodedWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EncodedWordsTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function texts(): iterable
    {
        yield 'plain ASCII' => ['Your statement', 'Your statement'];
        yield 'plain UTF-8 stays as it is' => ['Új számlája. Küldi: Hódmezővásárhely', 'Új számlája. Küldi: Hódmezővásárhely'];
        yield 'a base64 word' => ['=?UTF-8?B?w4Fkw6Ft?=', 'Ádám'];
        yield 'a quoted-printable word in Latin-2' => ['=?ISO-8859-2?Q?Sz=E1mla?=', 'Számla'];
        yield 'words joined across white space' => ['=?UTF-8?Q?Sz=C3=A1m?= =?UTF-8?Q?la?=', 'Számla'];
        yield 'a word beside plain UTF-8' => ['Új =?UTF-8?Q?sz=C3=A1mla?= kész', 'Új számla kész'];
        yield 'empty' => ['', ''];
    }

    #[DataProvider('texts')]
    public function testEncodedWordsAreDecodedAndTheRestKept(string $text, string $decoded): void
    {
        self::assertSame($decoded, EncodedWords::decode($text));
    }
}
