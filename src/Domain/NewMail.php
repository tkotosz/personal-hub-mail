<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * What counts as new mail: a message added to the mailbox that is no draft, nothing the owner
 * sent (mail to the owner's own address carries SENT too), no spam, nothing in the trash and no
 * chat. Mail a Gmail filter archives (skipping the inbox) counts.
 */
final readonly class NewMail
{
    /** @var list<string> Gmail's system labels (their ids and names are the same) */
    public const array NOT_NEW = ['DRAFT', 'SENT', 'SPAM', 'TRASH', 'CHAT'];

    /** @param list<string> $labels a message's label ids or names */
    #[NoThrow]
    public static function is(array $labels): bool
    {
        return array_intersect($labels, self::NOT_NEW) === [];
    }
}
