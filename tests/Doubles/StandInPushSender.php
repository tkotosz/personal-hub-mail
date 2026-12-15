<?php

declare(strict_types=1);

namespace App\Tests\Doubles;

use App\Domain\PushSender;

/** The push's sender in place of Google's signature check: `Bearer gmail-push` is the subscription's. */
final readonly class StandInPushSender implements PushSender
{
    public const string SIGNED = 'Bearer gmail-push';

    public function isGmailPush(string $authorization): bool
    {
        return $authorization === self::SIGNED;
    }
}
