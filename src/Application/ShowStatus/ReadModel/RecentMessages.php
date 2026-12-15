<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\ReadModel;

use RuntimeException;

/** The messages announced, as the status shows them. It can be down: that throws. */
interface RecentMessages
{
    /**
     * Up to `$count` of the messages announced last, newest first.
     *
     * @param int<0, 50> $count
     * @return list<AnnouncedMessage>
     * @throws RuntimeException the store is down
     */
    public function recent(int $count): array;
}
