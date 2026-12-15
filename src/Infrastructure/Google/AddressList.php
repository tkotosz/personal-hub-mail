<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use App\Domain\Address;

/**
 * A message's address header read into addresses: `Ada <ada@example.org>, "Lovelace, A." <a@x.org>,
 * b@x.org`. Commas inside quotes or angle brackets do not split; names lose their quotes; encoded
 * words (RFC 2047) are decoded.
 */
final readonly class AddressList
{
    /** @return list<Address> */
    public static function parse(string $header): array
    {
        $addresses = [];
        foreach (self::split($header) as $item) {
            $address = self::one($item);
            if ($address !== null) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /** @return list<string> */
    private static function split(string $header): array
    {
        $items = [];
        $current = '';
        $quoted = false;
        $angle = false;
        $length = strlen($header);
        for ($i = 0; $i < $length; ++$i) {
            $char = $header[$i];
            if ($char === '\\' && $quoted && $i + 1 < $length) {
                $current .= $char . $header[++$i];
                continue;
            }
            if ($char === '"') {
                $quoted = !$quoted;
            } elseif ($char === '<' && !$quoted) {
                $angle = true;
            } elseif ($char === '>' && !$quoted) {
                $angle = false;
            } elseif ($char === ',' && !$quoted && !$angle) {
                $items[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $items[] = $current;

        return array_values(array_filter(array_map(trim(...), $items), static fn (string $s): bool => $s !== ''));
    }

    private static function one(string $item): ?Address
    {
        $open = strrpos($item, '<');
        $close = strrpos($item, '>');
        if ($open === false || $close === false || $close < $open) {
            return str_contains($item, '@') ? new Address($item) : null;
        }
        $address = trim(substr($item, $open + 1, $close - $open - 1));
        $name = trim(substr($item, 0, $open));
        if (strlen($name) >= 2 && $name[0] === '"' && $name[strlen($name) - 1] === '"') {
            $name = stripcslashes(substr($name, 1, -1));
        }
        $name = trim(mb_decode_mimeheader($name));

        return $address === '' ? null : new Address($address, $name === '' ? null : $name);
    }
}
