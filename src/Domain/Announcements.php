<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What the hub is told of the changes mail made in the owner's mailbox. The change is made by then
 * and cannot be taken back, so telling never fails: what could not be told is lost (and logged). A
 * caller told of a failure would make the change again, and send the same mail twice.
 */
interface Announcements
{
    /** The message's labels changed; reading it, or moving it back to the inbox, is not told. */
    public function changed(UpdatedMessage $message, LabelChange $change): void;

    public function sent(SentMail $mail): void;
}
