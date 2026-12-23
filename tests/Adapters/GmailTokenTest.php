<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\NotConnected;
use App\Infrastructure\Google\GmailDown;
use App\Infrastructure\Google\GmailToken;
use App\Tests\Doubles\ArrayMemory;
use App\Tests\Doubles\SettableClock;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** The Gmail access token, kept between requests: each request has a GmailToken of its own. */
final class GmailTokenTest extends TestCase
{
    private ArrayMemory $memory;
    private int $asked = 0;

    protected function setUp(): void
    {
        $this->memory = new ArrayMemory();
    }

    #[Test]
    public function theNextRequestDoesNotAskConnectionsAgain(): void
    {
        self::assertSame('token-1', $this->request()->get());
        self::assertSame('token-1', $this->request()->get());

        self::assertSame(1, $this->asked);
        self::assertSame([300], $this->memory->seconds);
    }

    #[Test]
    public function aTokenIsNotKeptPastItsExpiry(): void
    {
        $this->request(expiresAt: '2026-12-15T08:02:00.000Z')->get();

        self::assertSame([120], $this->memory->seconds);
    }

    #[Test]
    public function aRefusedTokenIsAskedForAnew(): void
    {
        $token = $this->request();
        $token->get();
        $token->forget();

        self::assertSame([], $this->memory->kept);
        self::assertSame('token-2', $token->get());
    }

    #[Test]
    public function aMissingGrantIsNotKept(): void
    {
        $answer = $this->request(409, ['error' => 'not_connected'])->get();

        self::assertInstanceOf(NotConnected::class, $answer);
        self::assertSame([], $this->memory->kept);
        self::assertSame('token-2', $this->request()->get());
    }

    #[Test]
    public function connectionsNotAnsweringThrows(): void
    {
        $this->expectException(GmailDown::class);

        $this->request(502, ['error' => 'unavailable'])->get();
    }

    /** @param array<string, string>|null $body connections' answer, a token without it */
    private function request(
        int $status = 200,
        ?array $body = null,
        string $expiresAt = '2099-01-01T00:00:00.000Z',
    ): GmailToken {
        $http = new MockHttpClient(function () use ($status, $body, $expiresAt): MockResponse {
            ++$this->asked;
            $body ??= ['kind' => 'oauth2', 'accessToken' => "token-$this->asked", 'expiresAt' => $expiresAt];

            return new MockResponse(json_encode($body), ['http_code' => $status]);
        });
        $clock = new SettableClock();

        return new GmailToken(new Connections($http, 'mail.token', $clock), $this->memory, $clock);
    }
}
