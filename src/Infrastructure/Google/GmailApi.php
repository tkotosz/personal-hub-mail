<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use App\Domain\NotConnected;
use JsonException;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

use function Safe\json_decode;

/**
 * Calls to Gmail's REST API (gmail.googleapis.com, `users/me`), with the access token of the
 * connection granted to mail (personal-hub's connections service, provider `gmail`). Without a
 * connection a call gives NotConnected with connections' reason; a token Gmail refuses is asked for
 * anew next time; Gmail not answering throws. Nothing is logged of what it reads.
 */
final readonly class GmailApi
{
    public const string PROVIDER = 'gmail';
    private const string API = 'https://gmail.googleapis.com/gmail/v1/users/me';
    /** calls on their way at once: Gmail refuses a user's too many */
    private const int AT_ONCE = 5;

    public function __construct(private HttpClientInterface $http, private Connections $connections)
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
        $token = $this->token();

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
        $token = $this->token();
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

    private function token(): string|NotConnected
    {
        try {
            return $this->connections->credential(self::PROVIDER)->accessToken ?? new NotConnected('not_connected');
        } catch (NoCredential $missing) {
            return new NotConnected($missing->reason);
        } catch (ConnectionsUnavailable $exception) {
            throw new GmailDown('connections did not answer for Gmail', 0, $exception);
        }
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
        // the search is the owner's: an error names the path without it
        $what = explode('?', $what)[0];
        try {
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $exception) {
            throw new GmailDown("Gmail did not answer ($what)", 0, $exception);
        }
        try {
            $body = $content === '' ? [] : json_decode($content, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new GmailDown("Gmail answered $status with no JSON ($what)", 0, $exception);
        }
        $body = is_array($body) ? $body : [];
        if ($status === 401) {
            $this->connections->forget(self::PROVIDER);
            throw new TokenRefused('Gmail refused the access token: asked for anew next time');
        }
        if ($status === 403 && str_contains($content, 'insufficientPermissions')) {
            return new NotConnected('missing_scope');
        }

        return [$status, $body];
    }
}
