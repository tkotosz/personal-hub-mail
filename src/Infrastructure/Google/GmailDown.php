<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use RuntimeException;

/** Gmail (or connections, for its token) did not answer, or answered with an error: try again later. */
final class GmailDown extends RuntimeException
{
}
