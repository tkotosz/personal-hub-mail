<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\SaveAttachment\Component\KeepAttachment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An attachment's name made one safe path segment. */
final class KeepAttachmentTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function names(): iterable
    {
        yield 'a plain name' => ['bill.pdf', 'bill.pdf'];
        yield 'accents kept' => ['számla 2026.pdf', 'számla 2026.pdf'];
        yield 'slashes' => ['../../etc/passwd', '.._.._etc_passwd'];
        yield 'backslashes' => ['a\\b.pdf', 'a_b.pdf'];
        yield 'control characters' => ["a\x00\nb.pdf", 'a_b.pdf'];
        yield 'empty' => ['', 'attachment'];
        yield 'a dot' => ['.', 'attachment'];
        yield 'two dots' => ['..', 'attachment'];
        yield 'long' => [str_repeat('é', 250), str_repeat('é', 200)];
    }

    #[DataProvider('names')]
    public function testANameIsOneSafeSegment(string $name, string $segment): void
    {
        self::assertSame($segment, KeepAttachment::segment($name));
    }
}
