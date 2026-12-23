<?php

declare(strict_types=1);

namespace App\Infrastructure\Senders;

use App\Domain\SenderAnswer;
use App\Domain\Senders;
use App\Domain\Unsubscribe;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Asks a sender's server to stop sending with the POST RFC 8058 describes: no cookies, nothing of
 * the owner's but what the address itself holds, and no redirect followed (the RFC forbids them).
 * The address comes from outside, so the client it is given must refuse private networks.
 */
final readonly class HttpSenders implements Senders
{
    public function __construct(private HttpClientInterface $publicOnly)
    {
    }

    public function askToStop(Unsubscribe $unsubscribe): SenderAnswer
    {
        try {
            $status = $this->publicOnly->request('POST', $unsubscribe->address, [
                'body' => ['List-Unsubscribe' => 'One-Click'],
                'max_redirects' => 0,
                'timeout' => 10,
                'max_duration' => 15,
            ])->getStatusCode();
        } catch (ExceptionInterface) {
            return SenderAnswer::Unreachable;
        }

        return $status >= 200 && $status < 300 ? SenderAnswer::Accepted : SenderAnswer::Refused;
    }
}
