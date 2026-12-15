<?php

declare(strict_types=1);

namespace App\Domain;

/** Who sent a push: whether the request's credentials are those of the hub's Gmail push subscription. */
interface PushSender
{
    /** @param string $authorization the request's Authorization header ('' when it has none) */
    public function isGmailPush(string $authorization): bool;
}
