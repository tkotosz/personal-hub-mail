<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * The owner's Gmail, through the connection granted to mail. Without one every call gives
 * NotConnected; Gmail being down throws.
 */
interface Gmail
{
    /**
     * Starts or renews the watch: Gmail announces every change of the mailbox to the hub.
     *
     * @throws RuntimeException Gmail is down
     */
    public function watch(): WatchStarted|NotConnected;

    /**
     * The messages added after the point given, oldest first.
     *
     * @throws RuntimeException Gmail is down
     */
    public function history(HistoryId $after): HistoryChanges|HistoryExpired|NotConnected;

    /** @throws RuntimeException Gmail is down */
    public function currentHistoryId(): HistoryId|NotConnected;

    /**
     * The messages received since the time given that may be new mail (no drafts, sent mail, spam
     * or trash), oldest first: where the history is gone.
     *
     * @return list<AddedMessage>|NotConnected
     * @throws RuntimeException Gmail is down
     */
    public function receivedSince(DateTimeImmutable $since): array|NotConnected;

    /**
     * A message; unreadable when Gmail's answer for it is not as documented.
     *
     * @throws RuntimeException Gmail is down
     */
    public function message(string $id): MailMessage|MessageNotFound|UnreadableMessage|NotConnected;

    /**
     * The first attachment of the message with the name given.
     *
     * @throws RuntimeException Gmail is down
     */
    public function attachment(
        string $messageId,
        string $name,
    ): AttachmentContent|MessageNotFound|AttachmentNotFound|NotConnected;

    /**
     * Changes one message's labels (not its conversation's) by label name; a change into the state
     * the message is already in changes nothing. Gives the message's labels afterwards.
     *
     * @throws RuntimeException Gmail is down
     */
    public function update(
        string $messageId,
        LabelChange $change,
    ): UpdatedMessage|MessageNotFound|LabelNotFound|NotConnected;

    /** @throws RuntimeException Gmail is down or refused the message */
    public function send(OutgoingMail $mail): SentMail|NotConnected;
}
