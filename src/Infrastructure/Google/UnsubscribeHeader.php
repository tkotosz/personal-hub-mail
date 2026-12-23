<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use App\Domain\Unsubscribe;
use App\Domain\UnsubscribeWay;

use function Safe\preg_match;
use function Safe\preg_match_all;
use function Safe\preg_replace;

/**
 * A message's List-Unsubscribe header (RFC 2369), such as `<mailto:leave@example.org>,
 * <https://example.org/leave?u=1>`, with its List-Unsubscribe-Post companion (RFC 8058). One request
 * beats a web page, which beats an email: it asks the least of the reader. One request needs https.
 */
final readonly class UnsubscribeHeader
{
    public static function parse(string $list, string $post): ?Unsubscribe
    {
        preg_match_all('/<([^<>]+)>/', $list, $matches);
        $addresses = [];
        foreach ($matches[1] as $address) {
            // a long header is folded: the address goes on after white space
            $address = preg_replace('/\s+/', '', $address);
            $addresses[strtolower(explode(':', $address, 2)[0])] ??= $address;
        }
        $oneClick = preg_match('/^\s*List-Unsubscribe\s*=\s*One-Click\s*$/i', $post) === 1;

        return match (true) {
            isset($addresses['https']) => new Unsubscribe(
                $oneClick ? UnsubscribeWay::OneClick : UnsubscribeWay::Web,
                $addresses['https'],
            ),
            isset($addresses['http']) => new Unsubscribe(UnsubscribeWay::Web, $addresses['http']),
            isset($addresses['mailto']) => new Unsubscribe(UnsubscribeWay::Mail, $addresses['mailto']),
            default => null,
        };
    }
}
