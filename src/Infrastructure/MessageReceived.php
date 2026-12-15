<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Address;
use App\Domain\AttachmentInfo;
use App\Domain\MailMessage;
use DateTimeZone;

/**
 * The `mail.message.received` event's data: what a rule's check tests without a call first:
 * sender, recipients, subject, labels, the attachments' names; never the body.
 */
final readonly class MessageReceived
{
    public const string TYPE = 'mail.message.received';

    /** @return array<string, mixed> */
    public static function data(MailMessage $message): array
    {
        return [
            'id' => $message->id,
            'threadId' => $message->threadId,
            'from' => $message->from === null ? null : self::address($message->from),
            'to' => array_map(self::address(...), $message->to),
            'subject' => $message->subject,
            'receivedAt' => $message->receivedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
            'labels' => $message->labels,
            'attachments' => array_map(
                static fn (AttachmentInfo $a): array => [
                    'name' => $a->name,
                    'mimeType' => $a->mimeType,
                    'size' => $a->size,
                ],
                $message->attachments,
            ),
        ];
    }

    /** @return array{address: string, name: string|null} */
    private static function address(Address $address): array
    {
        return ['address' => $address->address, 'name' => $address->name];
    }
}
