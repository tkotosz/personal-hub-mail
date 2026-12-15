<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Infrastructure\Google\GooglePushSender;
use Firebase\JWT\JWT;
use LogicException;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;
use function Safe\openssl_pkey_get_details;
use function Safe\openssl_pkey_new;

/**
 * The push's sender checked as Google signs it: tokens made with a key of the test's own, published
 * as Google publishes its keys (a JWKS).
 */
final class GooglePushSenderTest extends TestCase
{
    private const string AUDIENCE = 'https://api.example.org/hooks/gmail';
    private const string SENDER = 'gmail-push-sender@example.iam.gserviceaccount.com';

    private static ?OpenSSLAsymmetricKey $key = null;
    private static ?OpenSSLAsymmetricKey $otherKey = null;

    /** @var list<string> the reasons logged for pushes refused */
    private static array $refusals = [];

    protected function setUp(): void
    {
        self::$refusals = [];
    }

    public function testTheSubscriptionsTokenPasses(): void
    {
        self::assertTrue(self::sender()->isGmailPush('Bearer ' . self::token([])));
        self::assertSame([], self::$refusals);
    }

    public function testARefusalIsLoggedWithItsReasonNeverTheToken(): void
    {
        $token = self::token(['aud' => 'https://elsewhere.example.org']);

        self::sender()->isGmailPush("Bearer $token");
        self::sender()->isGmailPush('');

        self::assertSame(['another audience', 'no bearer token'], self::$refusals);
    }

    public function testEveryClaimMustBeTheSubscriptions(): void
    {
        $sender = self::sender();

        self::assertFalse($sender->isGmailPush('Bearer ' . self::token(['aud' => 'https://elsewhere.example.org'])));
        self::assertFalse($sender->isGmailPush('Bearer ' . self::token(['email' => 'someone@example.org'])));
        self::assertFalse($sender->isGmailPush('Bearer ' . self::token(['email_verified' => false])));
        self::assertFalse($sender->isGmailPush('Bearer ' . self::token(['iss' => 'https://evil.example.org'])));
        self::assertTrue($sender->isGmailPush('Bearer ' . self::token(['iss' => 'accounts.google.com'])));
    }

    public function testAnExpiredTokenOrAnotherKeyFails(): void
    {
        $sender = self::sender();

        $expired = self::token(['exp' => time() - 3600, 'iat' => time() - 7200]);
        self::assertFalse($sender->isGmailPush("Bearer $expired"));
        self::assertFalse($sender->isGmailPush('Bearer ' . self::token([], self::otherKey())));
    }

    public function testNoTokenOrNoSettingsFails(): void
    {
        self::assertFalse(self::sender()->isGmailPush(''));
        self::assertFalse(self::sender()->isGmailPush('Basic abc'));
        self::assertFalse(self::sender()->isGmailPush('Bearer not-a-jwt'));
        self::assertFalse(self::sender(audience: '')->isGmailPush('Bearer ' . self::token([])));
    }

    public function testGooglesKeysNotReadThrows(): void
    {
        $sender = new GooglePushSender(
            new MockHttpClient(new MockResponse('down', ['http_code' => 503])),
            self::AUDIENCE,
            self::SENDER,
            GooglePushSender::GOOGLE_KEYS,
            self::logger(),
        );

        $this->expectException(RuntimeException::class);
        $sender->isGmailPush('Bearer ' . self::token([]));
    }

    private static function sender(string $audience = self::AUDIENCE): GooglePushSender
    {
        $rsa = openssl_pkey_get_details(self::key())['rsa'] ?? null;
        if (!is_array($rsa) || !is_string($rsa['n'] ?? null) || !is_string($rsa['e'] ?? null)) {
            throw new LogicException('no RSA key');
        }
        $jwks = ['keys' => [[
            'kty' => 'RSA',
            'alg' => 'RS256',
            'use' => 'sig',
            'kid' => 'test-key',
            'n' => self::base64url($rsa['n']),
            'e' => self::base64url($rsa['e']),
        ]]];

        return new GooglePushSender(
            new MockHttpClient(static function (string $method, string $url) use ($jwks): MockResponse {
                return $url === GooglePushSender::GOOGLE_KEYS
                    ? new MockResponse(json_encode($jwks))
                    : throw new LogicException("unexpected $url");
            }),
            $audience,
            self::SENDER,
            GooglePushSender::GOOGLE_KEYS,
            self::logger(),
        );
    }

    private static function logger(): LoggerInterface
    {
        return new class extends AbstractLogger {
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $reason = $context['reason'] ?? '';
                GooglePushSenderTest::refusedBecause(is_string($reason) ? $reason : '');
            }
        };
    }

    public static function refusedBecause(string $reason): void
    {
        self::$refusals[] = $reason;
    }

    /** @param array<string, mixed> $claims changed from the subscription's */
    private static function token(array $claims, ?OpenSSLAsymmetricKey $key = null): string
    {
        return JWT::encode([
            'iss' => 'https://accounts.google.com',
            'aud' => self::AUDIENCE,
            'email' => self::SENDER,
            'email_verified' => true,
            'sub' => '112233',
            'iat' => time(),
            'exp' => time() + 3600,
            ...$claims,
        ], $key ?? self::key(), 'RS256', 'test-key');
    }

    private static function key(): OpenSSLAsymmetricKey
    {
        return self::$key ??= self::newKey();
    }

    private static function otherKey(): OpenSSLAsymmetricKey
    {
        return self::$otherKey ??= self::newKey();
    }

    private static function newKey(): OpenSSLAsymmetricKey
    {
        return openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
