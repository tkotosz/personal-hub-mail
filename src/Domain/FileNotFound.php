<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No file at that path that mail may read (it reads its own folder, `mail/`). */
final readonly class FileNotFound implements DomainError
{
    #[NoThrow]
    public function __construct(public string $path)
    {
    }
}
