<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use RuntimeException;

/** Reading values out of a decoded JSON answer, as their documented types. */
final readonly class Json
{
    /**
     * A string (a number written as one, as Gmail's ids and times are); '' when missing.
     *
     * @param array<array-key, mixed> $object
     */
    public static function string(array $object, string $key): string
    {
        $value = $object[$key] ?? '';

        return match (true) {
            is_string($value) => $value,
            is_int($value) => (string) $value,
            default => throw new RuntimeException("Gmail answered a $key that is no string"),
        };
    }

    /**
     * An object; [] when missing.
     *
     * @param array<array-key, mixed> $object
     * @return array<array-key, mixed>
     */
    public static function object(array $object, string $key): array
    {
        $value = $object[$key] ?? [];

        return is_array($value) ? $value : throw new RuntimeException("Gmail answered a $key that is no object");
    }

    /**
     * A list of objects; [] when missing.
     *
     * @param array<array-key, mixed> $object
     * @return list<array<array-key, mixed>>
     */
    public static function objects(array $object, string $key): array
    {
        $list = [];
        foreach (self::object($object, $key) as $item) {
            $list[] = is_array($item) ? $item : throw new RuntimeException("Gmail answered a $key of no objects");
        }

        return $list;
    }

    /**
     * A list of strings; [] when missing.
     *
     * @param array<array-key, mixed> $object
     * @return list<string>
     */
    public static function strings(array $object, string $key): array
    {
        $list = [];
        foreach (self::object($object, $key) as $item) {
            $list[] = is_string($item) ? $item : throw new RuntimeException("Gmail answered a $key of no strings");
        }

        return $list;
    }
}
