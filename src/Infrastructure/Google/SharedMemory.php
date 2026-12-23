<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

/** Values kept in memory from one request to the next, each for some seconds; never on disk. */
interface SharedMemory
{
    public function get(string $key): ?string;

    public function keep(string $key, string $value, int $seconds): void;

    public function forget(string $key): void;
}
