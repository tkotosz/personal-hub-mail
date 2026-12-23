<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

/** Gmail refused the access token: no other call with it would do better. */
final class TokenRefused extends GmailDown
{
}
