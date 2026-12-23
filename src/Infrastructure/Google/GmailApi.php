<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use App\Domain\NotConnected;
use JsonException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

use function Safe\json_decode;
use function Safe\preg_match;

/**
 * Calls to Gmail's REST API (gmail.googleapis.com, `users/me`), with the access token of the
 * connection granted to mail (GmailToken). Without a connection a call gives NotConnected with
 * connections' reason; a token Gmail refuses is asked for anew next time; Gmail not answering
 * throws. Nothing is logged of what it reads.
 */
final readonly class GmailApi
{
    private const string HOST = 'https://gmail.googleapis.com';
    private const string ME = '/gmail/v1/users/me';
    private const string API = self::HOST . self::ME;
    /** calls on their way at once: Gmail refuses a user's too many */
    private const int AT_ONCE = 5;
    /**
     * reads in one batch request (developers.google.com/workspace/gmail/api/guides/batch): of 50,
     * Gmail refused half as too many at once (2026-12-23), 25 went through
     */
    private const int BATCH = 15;

    public function __construct(private HttpClientInterface $http, private GmailToken $token)
    {
    }

    /**
     * A call: its status and JSON body.
     *
     * @param array<string, mixed> $options
     * @return array{int, array<array-key, mixed>}|NotConnected
     */
    public function call(string $method, string $path, array $options = []): array|NotConnected
    {
        $token = $this->token->get();

        return $token instanceof NotConnected
            ? $token
            : $this->answer($this->start($token, $method, $path, $options), "$method $path");
    }

    /**
     * Makes several calls, a few at a time, whatever becomes of the others: each one's status and
     * JSON body, in the calls' order; status 0 where Gmail did not answer.
     *
     * @param list<array{string, string, 2?: array<string, mixed>}> $calls method, path, options
     * @return list<array{int, array<array-key, mixed>}>|NotConnected
     */
    public function each(array $calls): array|NotConnected
    {
        $token = $this->token->get();
        if ($token instanceof NotConnected) {
            return $token;
        }
        $answers = [];
        foreach (array_chunk($calls, self::AT_ONCE) as $some) {
            // each is sent when it is started: only the answers are waited for one after the other
            $started = array_map(
                fn (array $call): ResponseInterface => $this->start($token, $call[0], $call[1], $call[2] ?? []),
                $some,
            );
            foreach ($started as $i => $response) {
                try {
                    $answer = $this->answer($response, $some[$i][0] . ' ' . $some[$i][1]);
                } catch (GmailDown $down) {
                    // a refused token fails them all; one lost answer fails its own call
                    $answer = $down instanceof TokenRefused ? throw $down : [0, []];
                }
                if ($answer instanceof NotConnected) {
                    return $answer;
                }
                $answers[] = $answer;
            }
        }

        return $answers;
    }

    /**
     * Reads several paths, in batch requests: about half a second faster for 15 than `each`. What
     * Gmail refuses for now (too many at once) is asked again with `each`. Each one's status and
     * JSON body, in the paths' order; status 0 where Gmail did not answer.
     *
     * @param list<string> $paths
     * @return list<array{int, array<array-key, mixed>}>|NotConnected
     */
    public function read(array $paths): array|NotConnected
    {
        $token = $this->token->get();
        if ($token instanceof NotConnected) {
            return $token;
        }
        $answers = [];
        foreach (array_chunk($paths, self::BATCH) as $some) {
            $batch = $this->batch($token, $some);
            if ($batch instanceof NotConnected) {
                return $batch;
            }
            $answers = [...$answers, ...$batch];
        }
        $again = array_keys(array_filter(
            $answers,
            static fn (array $answer): bool => in_array($answer[0], [0, 403, 429], true) || $answer[0] >= 500,
        ));
        $second = $this->each(array_map(static fn (int $i): array => ['GET', $paths[$i]], $again));
        if ($second instanceof NotConnected) {
            return $second;
        }

        return array_values(array_replace($answers, array_combine($again, $second)));
    }

    /**
     * The body of a 200 answer; any other status throws.
     *
     * @param array{int, array<array-key, mixed>} $answer
     * @return array<array-key, mixed>
     */
    public static function ok(array $answer, string $what): array
    {
        if ($answer[0] === 0) {
            throw new GmailDown("Gmail did not answer to $what");
        }
        if ($answer[0] !== 200) {
            $error = Json::object($answer[1], 'error');
            $message = is_string($error['message'] ?? null) ? $error['message'] : '';
            throw new GmailDown("Gmail answered $answer[0] to $what" . ($message === '' ? '' : ": $message"));
        }

        return $answer[1];
    }

    /**
     * One batch request: each path's status and JSON body, status 0 for each when the batch as a
     * whole is refused.
     *
     * @param list<string> $paths
     * @return list<array{int, array<array-key, mixed>}>|NotConnected
     */
    private function batch(string $token, array $paths): array|NotConnected
    {
        $body = '';
        foreach ($paths as $path) {
            $body .= "--calls\r\nContent-Type: application/http\r\n\r\nGET " . self::ME . "$path\r\n\r\n";
        }
        try {
            $response = $this->http->request('POST', self::HOST . '/batch/gmail/v1', [
                'headers' => ['Authorization' => "Bearer $token", 'Content-Type' => 'multipart/mixed; boundary=calls'],
                'body' => "$body--calls--",
                'timeout' => 30,
            ]);
            $status = $response->getStatusCode();
            $type = $response->getHeaders(false)['content-type'][0] ?? '';
            $content = $response->getContent(false);
        } catch (ExceptionInterface $exception) {
            throw new GmailDown('Gmail did not answer (batch)', 0, $exception);
        }
        if ($status === 401) {
            throw $this->refused();
        }
        // the answers come in the calls' order: a complete HTTP answer in each part
        $boundary = trim(explode('boundary=', $type)[1] ?? '', '" ');
        $parts = $status === 200 && $boundary !== ''
            ? array_slice(explode("--$boundary", $content), 1, count($paths))
            : [];
        $answers = [];
        foreach ($paths as $i => $path) {
            $found = preg_match('#HTTP/[\d.]+ (\d{3})[^\n]*\n(?:[^\r\n]+\r?\n)*\r?\n(.*)$#s', $parts[$i] ?? '', $part);
            $answer = $found === 1 ? $this->parsed((int) $part[1], trim($part[2]), "GET $path") : [0, []];
            if ($answer instanceof NotConnected) {
                return $answer;
            }
            $answers[] = $answer;
        }

        return $answers;
    }

    /** @param array<string, mixed> $options */
    private function start(string $token, string $method, string $path, array $options = []): ResponseInterface
    {
        try {
            return $this->http->request($method, self::API . $path, [
                ...$options,
                'headers' => ['Authorization' => "Bearer $token", 'Accept' => 'application/json'],
                'timeout' => 30,
            ]);
        } catch (ExceptionInterface $exception) {
            throw new GmailDown("Gmail did not answer ($method)", 0, $exception);
        }
    }

    /** @return array{int, array<array-key, mixed>}|NotConnected */
    private function answer(ResponseInterface $response, string $what): array|NotConnected
    {
        try {
            return $this->parsed($response->getStatusCode(), $response->getContent(false), $what);
        } catch (ExceptionInterface $exception) {
            throw new GmailDown('Gmail did not answer (' . explode('?', $what)[0] . ')', 0, $exception);
        }
    }

    /** @return array{int, array<array-key, mixed>}|NotConnected */
    private function parsed(int $status, string $content, string $what): array|NotConnected
    {
        // the search is the owner's: an error names the path without it
        $what = explode('?', $what)[0];
        try {
            $body = $content === '' ? [] : json_decode($content, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new GmailDown("Gmail answered $status with no JSON ($what)", 0, $exception);
        }
        $body = is_array($body) ? $body : [];
        if ($status === 401) {
            throw $this->refused();
        }
        if ($status === 403 && str_contains($content, 'insufficientPermissions')) {
            return new NotConnected('missing_scope');
        }

        return [$status, $body];
    }

    private function refused(): TokenRefused
    {
        $this->token->forget();

        return new TokenRefused('Gmail refused the access token: asked for anew next time');
    }
}
