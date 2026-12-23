<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use Safe\Exceptions\ApcuException;

use function apcu_delete;
use function apcu_enabled;
use function apcu_store;
use function Safe\apcu_fetch;

/**
 * The server's memory, shared by its requests (APCu). The console has none (`apc.enable_cli` is
 * off): there nothing is kept, and the worker's Connections keeps the credential itself.
 */
final readonly class ApcuMemory implements SharedMemory
{
    public function get(string $key): ?string
    {
        if (!apcu_enabled()) {
            return null;
        }
        try {
            $value = apcu_fetch($key);
        } catch (ApcuException) {
            // nothing is kept, or not any more
            return null;
        }

        return is_string($value) ? $value : null;
    }

    public function keep(string $key, string $value, int $seconds): void
    {
        // 0 seconds would mean for ever
        if ($seconds > 0 && apcu_enabled()) {
            apcu_store($key, $value, $seconds);
        }
    }

    public function forget(string $key): void
    {
        if (apcu_enabled()) {
            apcu_delete($key);
        }
    }
}
