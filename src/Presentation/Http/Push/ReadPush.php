<?php

declare(strict_types=1);

namespace App\Presentation\Http\Push;

use App\Application\TakePush\Data\PushReceived;
use JsonException;
use Tkotosz\NoThrow\NoThrow;
use Turnout\Http\Routing\Matched;

/**
 * The request read into the command: its Authorization header, and the history id in the Pub/Sub
 * message (`{"message": {"data": base64 of {"emailAddress", "historyId"}}}`); null when the body
 * holds none.
 */
final readonly class ReadPush
{
    /** @param Matched<array{}> $matched */
    public function __invoke(Matched $matched): PushReceived
    {
        return new PushReceived(
            $matched->request->getHeaderLine('authorization'),
            self::historyId((string) $matched->request->getBody()),
        );
    }

    #[NoThrow]
    private static function historyId(string $body): ?string
    {
        try {
            $push = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
            $data = is_array($push) && is_array($push['message'] ?? null) ? $push['message']['data'] ?? null : null;
            // false is an answer here (no base64), not a failure: PHP's own function
            // @phpstan-ignore theCodingMachineSafe.function
            $decoded = is_string($data) ? base64_decode($data, true) : false;
            $notification = is_string($decoded) ? json_decode($decoded, true, 4, JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            return null;
        }
        $historyId = is_array($notification) ? $notification['historyId'] ?? null : null;

        return is_int($historyId) || is_string($historyId) ? (string) $historyId : null;
    }
}
