<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Domain\Address;
use App\Domain\AttachmentInfo;
use App\Domain\NotConnected;
use DateTimeImmutable;
use DateTimeZone;

/** What the subgraph's fields share: arguments read, and values written in the schema's shape. */
final readonly class Values
{
    public static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** @return list<string> */
    public static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    /**
     * An input object or list; [] when missing.
     *
     * @param array<array-key, mixed> $args
     * @return array<array-key, mixed>
     */
    public static function object(array $args, string $name): array
    {
        return is_array($args[$name] ?? null) ? $args[$name] : [];
    }

    /**
     * A mutation's answer when it could not be done.
     *
     * @param list<string>|null $path
     * @return array{userErrors: list<array{path: list<string>|null, code: string, message: string}>}
     */
    public static function failed(?array $path, string $code, string $message): array
    {
        return ['userErrors' => [['path' => $path, 'code' => $code, 'message' => $message]]];
    }

    /** @return ($time is null ? null : string) */
    public static function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /** @return array{address: string, name: string|null} */
    public static function address(Address $address): array
    {
        return ['address' => $address->address, 'name' => $address->name];
    }

    /** @return array{name: string, mimeType: string, size: int} */
    public static function attachment(AttachmentInfo $attachment): array
    {
        return ['name' => $attachment->name, 'mimeType' => $attachment->mimeType, 'size' => $attachment->size];
    }

    /** Why there is no Gmail to use, and what the owner does about it. */
    public static function notConnected(NotConnected $problem): string
    {
        return match ($problem->reason) {
            'not_configured' => "Gmail's push is not set up on this server.",
            'missing_scope' => 'The Gmail connection lacks a permission mail needs: connect it again with every scope.',
            'failing' => 'The Gmail connection fails: connect it again on the Connections screen.',
            default => 'mail has no Gmail connection: connect Gmail and grant it to mail on the Connections screen.',
        };
    }
}
