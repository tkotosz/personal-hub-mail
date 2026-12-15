<?php

declare(strict_types=1);

namespace App\Application\ReadNewMail\Data;

use Tkotosz\NoThrow\NoThrow;

/**
 * What a round read: whether it read at all, how many messages it announced, whether the history
 * was gone, and the ids of messages skipped because Gmail's answer could not be read.
 */
final readonly class MailRead
{
    /** @param list<string> $skipped */
    #[NoThrow]
    public function __construct(
        public bool $read,
        public int $announced = 0,
        public bool $gap = false,
        public array $skipped = [],
    ) {
    }
}
