<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use App\Domain\PushSender;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use JsonException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

use function Safe\preg_match;

/**
 * Whether a push came from the hub's Gmail push subscription: Pub/Sub signs each push with an
 * OpenID Connect token of the subscription's service account. The token's signature is checked
 * against Google's published keys, then its issuer, its audience (the push address), its
 * service account and that the address is verified. Without both settings nothing passes. A push
 * refused is logged with the check it failed (never the token).
 */
final readonly class GooglePushSender implements PushSender
{
    public const string GOOGLE_KEYS = 'https://www.googleapis.com/oauth2/v3/certs';
    private const array ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    /**
     * @param string $audience the push address the subscription names (`https://api.<domain>/hooks/gmail`)
     * @param string $serviceAccount the service account that signs the pushes
     */
    public function __construct(
        private HttpClientInterface $http,
        private string $audience,
        private string $serviceAccount,
        private string $keysUrl,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws RuntimeException Google's keys could not be read: the push is answered 500 and sent again */
    public function isGmailPush(string $authorization): bool
    {
        if ($this->audience === '' || $this->serviceAccount === '') {
            return $this->refused('the push is not set up here (MAIL_PUSH_AUDIENCE, MAIL_PUSH_SENDER)');
        }
        if (
            preg_match('/^Bearer ([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)$/', $authorization, $token) !== 1
            || !isset($token[1])
        ) {
            return $this->refused('no bearer token');
        }
        $keys = $this->keys();
        try {
            $claims = (array) JWT::decode($token[1], JWK::parseKeySet($keys, 'RS256'));
        } catch (Throwable $invalid) {
            // a wrong signature, an unknown key, an expired token, a token not yet valid
            return $this->refused('the token is not valid: ' . $invalid->getMessage());
        }

        return match (true) {
            !in_array($claims['iss'] ?? null, self::ISSUERS, true) => $this->refused('not issued by Google'),
            ($claims['aud'] ?? null) !== $this->audience => $this->refused('another audience'),
            ($claims['email'] ?? null) !== $this->serviceAccount => $this->refused('another service account'),
            ($claims['email_verified'] ?? null) !== true => $this->refused('the address is not verified'),
            default => true,
        };
    }

    private function refused(string $reason): false
    {
        $this->logger->warning('A Gmail push refused: {reason}', ['reason' => $reason]);

        return false;
    }

    /** @return array<array-key, mixed> Google's key set (JWKS) */
    private function keys(): array
    {
        try {
            $keys = json_decode(
                $this->http->request('GET', $this->keysUrl, ['timeout' => 10])->getContent(),
                true,
                16,
                JSON_THROW_ON_ERROR,
            );
        } catch (ExceptionInterface | JsonException $exception) {
            throw new RuntimeException("Google's keys could not be read", 0, $exception);
        }

        return is_array($keys) ? $keys : throw new RuntimeException("Google's keys are no key set");
    }
}
