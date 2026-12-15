<?php

declare(strict_types=1);

namespace App\Infrastructure\Files;

use App\Domain\FileContent;
use App\Domain\FileNotFound;
use App\Domain\Files;
use App\Domain\SavedFile;
use JsonException;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The hub's files service over its internal HTTP API (personal-hub `contract/files.md`), as mail
 * with its service token: it writes and reads its own folder, `mail/`.
 */
final readonly class HttpFiles implements Files
{
    public function __construct(
        private HttpClientInterface $http,
        private string $serviceToken,
        private string $baseUrl,
    ) {
    }

    public function save(string $path, string $bytes, string $mediaType): SavedFile
    {
        try {
            $response = $this->http->request('PUT', $this->url($path), [
                'headers' => ['Authorization' => "Bearer $this->serviceToken", 'Content-Type' => $mediaType],
                'body' => $bytes,
                'timeout' => 120,
            ]);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException("files did not answer for $path", 0, $exception);
        }
        if ($status !== 200 && $status !== 201) {
            throw new RuntimeException("files answered $status for $path");
        }
        try {
            $file = json_decode($content, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException("files answered no JSON for $path", 0, $exception);
        }
        $id = is_array($file) && is_string($file['id'] ?? null) ? $file['id'] : '';
        $saved = is_array($file) && is_string($file['path'] ?? null) ? $file['path'] : $path;

        return $id === '' ? throw new RuntimeException("files answered no id for $path") : new SavedFile($id, $saved);
    }

    public function read(string $path): FileContent|FileNotFound
    {
        try {
            $response = $this->http->request('GET', $this->url($path), [
                'headers' => ['Authorization' => "Bearer $this->serviceToken"],
                'timeout' => 120,
            ]);
            $status = $response->getStatusCode();
            if ($status === 404 || $status === 403) {
                return new FileNotFound($path);
            }
            if ($status !== 200) {
                throw new RuntimeException("files answered $status for $path");
            }
            $bytes = $response->getContent();
            $type = $response->getHeaders()['content-type'][0] ?? 'application/octet-stream';
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException("files did not answer for $path", 0, $exception);
        }

        return new FileContent(basename($path), $type, $bytes);
    }

    private function url(string $path): string
    {
        $segments = array_map(rawurlencode(...), explode('/', trim($path, '/')));

        return rtrim($this->baseUrl, '/') . '/files/' . implode('/', $segments);
    }
}
