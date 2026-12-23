<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\Unsubscribe;
use App\Domain\UnsubscribeWay;
use App\Infrastructure\Google\UnsubscribeHeader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnsubscribeHeaderTest extends TestCase
{
    #[DataProvider('headers')]
    public function testTheEasiestWayOutIsTaken(string $list, string $post, ?Unsubscribe $expected): void
    {
        self::assertEquals($expected, UnsubscribeHeader::parse($list, $post));
    }

    /** @return array<string, array{string, string, Unsubscribe|null}> */
    public static function headers(): array
    {
        $post = 'List-Unsubscribe=One-Click';
        $web = 'https://example.org/leave?u=1';
        $page = new Unsubscribe(UnsubscribeWay::Web, $web);

        return [
            'no header' => ['', '', null],
            'one request' => [
                "<mailto:leave@example.org>, <$web>",
                $post,
                new Unsubscribe(UnsubscribeWay::OneClick, $web),
            ],
            'a page without the companion' => ["<$web>", '', $page],
            'one request needs https' => [
                '<http://example.org/leave>',
                $post,
                new Unsubscribe(UnsubscribeWay::Web, 'http://example.org/leave'),
            ],
            'an email only' => [
                '<mailto:leave@example.org?subject=out>',
                $post,
                new Unsubscribe(UnsubscribeWay::Mail, 'mailto:leave@example.org?subject=out'),
            ],
            'a folded address' => ["<https://example.org/\r\n leave?u=1>", '', $page],
            'another scheme' => ['<ftp://example.org/leave>', '', null],
            'no brackets' => [$web, '', null],
        ];
    }
}
