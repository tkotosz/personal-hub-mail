<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\FileContent;
use App\Domain\FileNotFound;
use App\Domain\SavedFile;
use App\Infrastructure\Files\HttpFiles;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** The files client against the files service's documented answers (personal-hub contract/files.md). */
final class HttpFilesTest extends TestCase
{
    public function testAFileIsWrittenWithTheServiceTokenUnderItsEncodedPath(): void
    {
        $asked = [];
        $files = self::files(static function (string $method, string $url, array $options) use (&$asked): MockResponse {
            $asked = [$method, $url, $options['body'] ?? null, $options['normalized_headers'] ?? []];

            return new MockResponse(
                json_encode(['id' => 'f1', 'path' => 'mail/attachments/2026-12/m1/számla 1.pdf']),
                ['http_code' => 201],
            );
        });

        $saved = $files->save('mail/attachments/2026-12/m1/számla 1.pdf', '%PDF', 'application/pdf');

        self::assertEquals(new SavedFile('f1', 'mail/attachments/2026-12/m1/számla 1.pdf'), $saved);
        self::assertSame('PUT', $asked[0]);
        self::assertSame('http://files:8080/files/mail/attachments/2026-12/m1/sz%C3%A1mla%201.pdf', $asked[1]);
        self::assertSame('%PDF', $asked[2]);
        $headers = $asked[3];
        self::assertIsArray($headers);
        self::assertSame(['Authorization: Bearer mail.token'], $headers['authorization'] ?? null);
        self::assertSame(['Content-Type: application/pdf'], $headers['content-type'] ?? null);
    }

    public function testAWriteRefusedThrows(): void
    {
        $files = self::files(static fn (): MockResponse => new MockResponse('{}', ['http_code' => 403]));

        $this->expectException(RuntimeException::class);
        $files->save('bills/x.pdf', '', 'application/pdf');
    }

    public function testAFileIsReadWithItsType(): void
    {
        $files = self::files(static fn (): MockResponse => new MockResponse('%PDF', [
            'response_headers' => ['content-type' => 'application/pdf'],
        ]));

        self::assertEquals(new FileContent('a.pdf', 'application/pdf', '%PDF'), $files->read('mail/out/a.pdf'));
    }

    public function testAFileMissingOrNotMailsIsNotFound(): void
    {
        $missing = self::files(static fn (): MockResponse => new MockResponse('{}', ['http_code' => 404]));
        $forbidden = self::files(static fn (): MockResponse => new MockResponse('{}', ['http_code' => 403]));

        self::assertEquals(new FileNotFound('mail/a.pdf'), $missing->read('mail/a.pdf'));
        self::assertEquals(new FileNotFound('bills/a.pdf'), $forbidden->read('bills/a.pdf'));
    }

    public function testFilesDownThrows(): void
    {
        $files = self::files(static fn (): MockResponse => new MockResponse('', ['http_code' => 503]));

        $this->expectException(RuntimeException::class);
        $files->read('mail/a.pdf');
    }

    private static function files(callable $answer): HttpFiles
    {
        return new HttpFiles(new MockHttpClient($answer), 'mail.token', 'http://files:8080');
    }
}
