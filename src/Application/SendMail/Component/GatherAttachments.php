<?php

declare(strict_types=1);

namespace App\Application\SendMail\Component;

use App\Application\SendMail\Data\CheckedMail;
use App\Domain\FileContent;
use App\Domain\FileNotFound;
use App\Domain\Files;
use App\Domain\InvalidMail;
use App\Domain\OutgoingMail;

/**
 * The files to attach read from the hub's files (mail reads its own folder, `mail/`), at most 18 MB
 * in all (Gmail takes 25 MB once encoded). The files service can be down: that throws.
 */
final readonly class GatherAttachments
{
    public const int MAX_BYTES = 18_000_000;

    public function __construct(private Files $files)
    {
    }

    public function __invoke(CheckedMail $mail): OutgoingMail|FileNotFound|InvalidMail
    {
        $attachments = [];
        $bytes = 0;
        foreach ($mail->attachments as $path) {
            $file = $this->files->read($path);
            if (!$file instanceof FileContent) {
                return $file;
            }
            $bytes += strlen($file->bytes);
            if ($bytes > self::MAX_BYTES) {
                return new InvalidMail('attachments', 'The files attached are at most 18 MB in all.');
            }
            $attachments[] = $file;
        }

        return new OutgoingMail($mail->to, $mail->subject, $mail->text, $attachments);
    }
}
