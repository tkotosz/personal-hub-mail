<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * The messages announced (`mail.message.received`), by id only, for 30 days: each is announced
 * once. It can be down, as a database can: that throws.
 */
interface ReceivedMessages
{
    /** @throws RuntimeException the store is down */
    public function has(string $id): bool;

    /**
     * Announces the message (`mail.message.received`, its headers, labels and attachments; never
     * the body) and keeps its id, in one transaction; a message kept already is not announced again.
     *
     * @return bool whether it was announced now
     * @throws RuntimeException the store is down
     */
    public function announce(MailMessage $message, DateTimeImmutable $at): bool;

    /**
     * Forgets the messages announced before the time given.
     *
     * @return int how many
     * @throws RuntimeException the store is down
     */
    public function forgetBefore(DateTimeImmutable $before): int;
}
