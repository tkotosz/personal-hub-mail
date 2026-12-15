<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** The hub's files service, as mail uses it (its own folder `mail/`). It can be down: that throws. */
interface Files
{
    /**
     * Writes the file, replacing one at that path.
     *
     * @throws RuntimeException files is down or refused the write
     */
    public function save(string $path, string $bytes, string $mediaType): SavedFile;

    /**
     * Reads a file mail may read.
     *
     * @throws RuntimeException files is down
     */
    public function read(string $path): FileContent|FileNotFound;
}
