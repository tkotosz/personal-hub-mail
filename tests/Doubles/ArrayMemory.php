<?php

declare(strict_types=1);

namespace App\Tests\Doubles;

use App\Infrastructure\Google\SharedMemory;

/** What is kept between requests, in an array, with the seconds it was kept for. */
final class ArrayMemory implements SharedMemory
{
    /** @var array<string, string> */
    public array $kept = [];
    /** @var list<int> */
    public array $seconds = [];

    public function get(string $key): ?string
    {
        return $this->kept[$key] ?? null;
    }

    public function keep(string $key, string $value, int $seconds): void
    {
        $this->kept[$key] = $value;
        $this->seconds[] = $seconds;
    }

    public function forget(string $key): void
    {
        unset($this->kept[$key]);
    }
}
