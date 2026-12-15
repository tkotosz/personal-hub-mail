<?php

declare(strict_types=1);

namespace App\Application\SendMail\Component;

use App\Application\SendMail\Data\CheckedMail;
use App\Application\SendMail\Data\MailToSend;
use App\Domain\EmailAddress;
use App\Domain\InvalidMail;
use Tkotosz\NoThrow\NoThrow;

/**
 * The mail checked: 1 to 20 recipients, each one address; a subject of 1 to 250 characters on one
 * line; a text of at most 100,000 characters; at most 10 attachments.
 */
final readonly class CheckMail
{
    public const int MAX_RECIPIENTS = 20;
    public const int MAX_SUBJECT = 250;
    public const int MAX_TEXT = 100_000;
    public const int MAX_ATTACHMENTS = 10;

    #[NoThrow]
    public function __invoke(MailToSend $mail): CheckedMail|InvalidMail
    {
        if ($mail->to === [] || count($mail->to) > self::MAX_RECIPIENTS) {
            return new InvalidMail('to', 'Send to 1 to ' . self::MAX_RECIPIENTS . ' addresses.');
        }
        $to = [];
        foreach ($mail->to as $text) {
            $address = EmailAddress::from($text);
            if ($address === null) {
                return new InvalidMail('to', "\"$text\" is not an email address.");
            }
            $to[] = $address;
        }
        $subject = trim($mail->subject);
        if ($subject === '' || mb_strlen($subject) > self::MAX_SUBJECT || preg_match('/[\r\n]/', $subject) === 1) {
            return new InvalidMail('subject', 'A subject is 1 to ' . self::MAX_SUBJECT . ' characters on one line.');
        }
        if (mb_strlen($mail->text) > self::MAX_TEXT) {
            return new InvalidMail('text', 'The text is at most 100,000 characters.');
        }
        if (count($mail->attachments) > self::MAX_ATTACHMENTS) {
            return new InvalidMail('attachments', 'At most ' . self::MAX_ATTACHMENTS . ' files can be attached.');
        }

        return new CheckedMail($to, $subject, $mail->text, $mail->attachments);
    }
}
