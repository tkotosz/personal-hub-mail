<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\SenderAnswer;
use App\Domain\Unsubscribe;
use App\Domain\UnsubscribeWay;
use App\Infrastructure\Senders\HttpSenders;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The request RFC 8058 describes, and what is made of the answers to it. */
final class HttpSendersTest extends TestCase
{
    public function testTheSenderGetsTheOneRequest(): void
    {
        $response = new MockResponse('');

        self::assertSame(SenderAnswer::Accepted, new HttpSenders(new MockHttpClient($response))->askToStop(
            self::at('https://news.example/leave?u=1'),
        ));
        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://news.example/leave?u=1', $response->getRequestUrl());
        self::assertSame('List-Unsubscribe=One-Click', $response->getRequestOptions()['body'] ?? null);
        self::assertSame(0, $response->getRequestOptions()['max_redirects'] ?? null);
    }

    #[DataProvider('answers')]
    public function testItsAnswerIsTold(MockResponse $response, SenderAnswer $expected): void
    {
        self::assertSame($expected, new HttpSenders(new MockHttpClient($response))->askToStop(
            self::at('https://news.example/leave'),
        ));
    }

    /** @return array<string, array{MockResponse, SenderAnswer}> */
    public static function answers(): array
    {
        return [
            'accepted' => [new MockResponse('', ['http_code' => 202]), SenderAnswer::Accepted],
            'a redirect is not followed' => [
                new MockResponse('', ['http_code' => 302, 'redirect_url' => 'https://elsewhere.example/']),
                SenderAnswer::Refused,
            ],
            'refused' => [new MockResponse('', ['http_code' => 500]), SenderAnswer::Refused],
            'no answer' => [new MockResponse('', ['error' => 'timeout']), SenderAnswer::Unreachable],
        ];
    }

    public function testAPrivateAddressIsNeverAsked(): void
    {
        $inside = new MockHttpClient(static fn (): MockResponse => self::fail('A private address was asked'));

        self::assertSame(
            SenderAnswer::Unreachable,
            new HttpSenders(new NoPrivateNetworkHttpClient($inside))->askToStop(self::at('https://10.0.0.5/leave')),
        );
    }

    private static function at(string $address): Unsubscribe
    {
        return new Unsubscribe(UnsubscribeWay::OneClick, $address);
    }
}
