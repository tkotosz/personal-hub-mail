<?php

declare(strict_types=1);

namespace App\Tests\Doubles;

use App\Domain\FileContent;
use App\Domain\FileNotFound;
use App\Domain\Files;
use App\Domain\SavedFile;

/** The hub's files in memory: mail's folder only, as the real service grants it. */
final class StandInFiles implements Files
{
    /** @var array<string, FileContent> by path */
    public array $files = [];

    public function put(string $path, string $bytes, string $mediaType = 'application/pdf'): void
    {
        $this->files[$path] = new FileContent(basename($path), $mediaType, $bytes);
    }

    public function save(string $path, string $bytes, string $mediaType): SavedFile
    {
        $this->put($path, $bytes, $mediaType);

        return new SavedFile('file-' . md5($path), $path);
    }

    public function read(string $path): FileContent|FileNotFound
    {
        // the files service answers 403 outside mail's folder: mail sees no file there
        return str_starts_with($path, 'mail/') && isset($this->files[$path])
            ? $this->files[$path]
            : new FileNotFound($path);
    }
}
