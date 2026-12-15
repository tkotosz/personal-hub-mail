<?php

declare(strict_types=1);

namespace App\Application\SaveAttachment\Component;

use App\Application\SaveAttachment\Data\FetchedAttachment;
use App\Domain\Files;
use App\Domain\SavedFile;
use DateTimeZone;

use function Safe\preg_replace;

/**
 * The attachment written to mail's folder: by the month it was received and its message, under a
 * name made safe for a path. The files service can be down: that throws.
 */
final readonly class KeepAttachment
{
    public function __construct(private Files $files)
    {
    }

    public function __invoke(FetchedAttachment $attachment): SavedFile
    {
        $content = $attachment->content;
        $month = $content->receivedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m');

        return $this->files->save(
            "mail/attachments/$month/" . self::segment($attachment->messageId) . '/' . self::segment($content->name),
            $content->bytes,
            $content->mimeType,
        );
    }

    /** One path segment: no slashes, no control characters, not empty, not a dot name. */
    public static function segment(string $name): string
    {
        $safe = trim(preg_replace('/[\/\\\\\x00-\x1F\x7F]+/', '_', $name));
        $safe = mb_substr($safe, 0, 200);

        return $safe === '' || $safe === '.' || $safe === '..' ? 'attachment' : $safe;
    }
}
