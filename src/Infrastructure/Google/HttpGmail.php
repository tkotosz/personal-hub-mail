<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use App\Domain\AddedMessage;
use App\Domain\AttachmentContent;
use App\Domain\AttachmentNotFound;
use App\Domain\EmailAddress;
use App\Domain\Gmail;
use App\Domain\HistoryChanges;
use App\Domain\HistoryExpired;
use App\Domain\HistoryId;
use App\Domain\LabelChange;
use App\Domain\LabelNotFound;
use App\Domain\MailMessage;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;
use App\Domain\OutgoingMail;
use App\Domain\SentMail;
use App\Domain\UnreadableMessage;
use App\Domain\UpdatedMessage;
use App\Domain\WatchStarted;
use DateTimeImmutable;
use JsonException;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use RuntimeException;
use Safe\DateTimeImmutable as SafeTime;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

use function Safe\preg_match;

/**
 * The owner's Gmail over its REST API (gmail.googleapis.com, `users/me`), with the access token
 * of the connection granted to mail (personal-hub's connections service, provider `gmail`).
 * Without a connection every call gives NotConnected with connections' reason; a token Gmail
 * refuses is asked for anew next time; Gmail not answering throws. Nothing is logged of what it
 * reads.
 */
final class HttpGmail implements Gmail
{
    public const string PROVIDER = 'gmail';
    private const string API = 'https://gmail.googleapis.com/gmail/v1/users/me';
    /** messages listed per page (Gmail's most) */
    private const int PAGE = 500;
    /** what a Gmail message id looks like */
    private const string MESSAGE_ID = '/^[A-Za-z0-9]{1,64}$/';

    /** @var array<string, string>|null label id → name, read once per process */
    private ?array $labels = null;

    /**
     * @param string $topic the Pub/Sub topic Gmail announces to (`projects/<project>/topics/<topic>`);
     *     '' where Gmail's push is not set up: no watch
     */
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly Connections $connections,
        private readonly string $topic,
    ) {
    }

    public function watch(): WatchStarted|NotConnected
    {
        if ($this->topic === '') {
            return new NotConnected('not_configured');
        }
        $answer = $this->call('POST', '/watch', ['json' => ['topicName' => $this->topic]]);
        if ($answer instanceof NotConnected) {
            return $answer;
        }
        $body = self::ok($answer, 'watch');
        $expiration = Json::string($body, 'expiration');
        if (preg_match('/^[0-9]{1,16}$/', $expiration) !== 1) {
            throw new RuntimeException('Gmail started a watch without its expiry');
        }

        return new WatchStarted(self::historyId($body), new SafeTime('@' . intdiv((int) $expiration, 1000)));
    }

    public function history(HistoryId $after): HistoryChanges|HistoryExpired|NotConnected
    {
        $added = [];
        $newest = $after;
        $page = null;
        do {
            $answer = $this->call('GET', '/history', ['query' => [
                'startHistoryId' => $after->asString(),
                'historyTypes' => 'messageAdded',
                'maxResults' => self::PAGE,
                ...($page === null ? [] : ['pageToken' => $page]),
            ]]);
            if ($answer instanceof NotConnected) {
                return $answer;
            }
            if ($answer[0] === 404) {
                return new HistoryExpired();
            }
            $body = self::ok($answer, 'history');
            foreach (Json::objects($body, 'history') as $entry) {
                foreach (Json::objects($entry, 'messagesAdded') as $messageAdded) {
                    $message = Json::object($messageAdded, 'message');
                    $id = Json::string($message, 'id');
                    if ($id !== '') {
                        $added[] = new AddedMessage($id, Json::strings($message, 'labelIds'));
                    }
                }
            }
            $newest = self::historyId($body);
            $page = Json::string($body, 'nextPageToken');
        } while ($page !== '');

        return new HistoryChanges($added, $newest);
    }

    public function currentHistoryId(): HistoryId|NotConnected
    {
        $answer = $this->call('GET', '/profile');

        return $answer instanceof NotConnected ? $answer : self::historyId(self::ok($answer, 'profile'));
    }

    public function receivedSince(DateTimeImmutable $since): array|NotConnected
    {
        $ids = [];
        $page = null;
        do {
            $answer = $this->call('GET', '/messages', ['query' => [
                // spam and trash are left out unless asked for
                'q' => 'after:' . $since->getTimestamp() . ' -in:sent -in:drafts -in:chats',
                'maxResults' => self::PAGE,
                ...($page === null ? [] : ['pageToken' => $page]),
            ]]);
            if ($answer instanceof NotConnected) {
                return $answer;
            }
            $body = self::ok($answer, 'messages');
            foreach (Json::objects($body, 'messages') as $message) {
                $id = Json::string($message, 'id');
                if ($id !== '') {
                    $ids[] = new AddedMessage($id, []);
                }
            }
            $page = Json::string($body, 'nextPageToken');
        } while ($page !== '');

        // Gmail lists the newest first
        return array_reverse($ids);
    }

    public function message(string $id): MailMessage|MessageNotFound|UnreadableMessage|NotConnected
    {
        $message = $this->full($id);
        if (!is_array($message)) {
            return $message;
        }
        try {
            $labels = $this->labelNames(Json::strings($message, 'labelIds'));
            if ($labels instanceof NotConnected) {
                return $labels;
            }

            return GmailMessage::read($message, $labels);
        } catch (GmailDown $down) {
            throw $down;
        } catch (Throwable) {
            // Gmail answered, but not as documented: this message is skipped, not the mail after it
            return new UnreadableMessage($id);
        }
    }

    public function attachment(
        string $messageId,
        string $name,
    ): AttachmentContent|MessageNotFound|AttachmentNotFound|NotConnected {
        $message = $this->full($messageId);
        if (!is_array($message)) {
            return $message;
        }
        $part = GmailMessage::attachmentPart(Json::object($message, 'payload'), $name);
        if ($part === null) {
            return new AttachmentNotFound($messageId, $name);
        }
        $body = Json::object($part, 'body');
        $data = Json::string($body, 'data');
        $attachmentId = Json::string($body, 'attachmentId');
        if ($data === '' && $attachmentId !== '') {
            $answer = $this->call(
                'GET',
                '/messages/' . rawurlencode($messageId) . '/attachments/' . rawurlencode($attachmentId),
            );
            if ($answer instanceof NotConnected) {
                return $answer;
            }
            $data = Json::string(self::ok($answer, 'attachment'), 'data');
        }

        return new AttachmentContent(
            $name,
            Json::string($part, 'mimeType') === '' ? 'application/octet-stream' : Json::string($part, 'mimeType'),
            GmailMessage::decode($data),
            GmailMessage::receivedAt($message),
        );
    }

    public function update(
        string $messageId,
        LabelChange $change,
    ): UpdatedMessage|MessageNotFound|LabelNotFound|NotConnected {
        if (preg_match(self::MESSAGE_ID, $messageId) !== 1) {
            return new MessageNotFound($messageId);
        }
        $add = $this->labelIds($change->add);
        if (!is_array($add)) {
            return $add;
        }
        $remove = $this->labelIds($change->remove);
        if (!is_array($remove)) {
            return $remove;
        }
        $answer = $this->call('POST', '/messages/' . $messageId . '/modify', ['json' => [
            'addLabelIds' => $add,
            'removeLabelIds' => $remove,
        ]]);
        if ($answer instanceof NotConnected) {
            return $answer;
        }
        if ($answer[0] === 404 || $answer[0] === 400) {
            return new MessageNotFound($messageId);
        }
        $ids = Json::strings(self::ok($answer, 'modify'), 'labelIds');
        $names = $this->labelNames($ids);
        if ($names instanceof NotConnected) {
            return $names;
        }

        return new UpdatedMessage($messageId, array_map(static fn (string $id): string => $names[$id] ?? $id, $ids));
    }

    public function send(OutgoingMail $mail): SentMail|NotConnected
    {
        $profile = $this->call('GET', '/profile');
        if ($profile instanceof NotConnected) {
            return $profile;
        }
        $email = new Email()
            ->from(Json::string(self::ok($profile, 'profile'), 'emailAddress'))
            ->to(...array_map(static fn (EmailAddress $a): string => $a->asString(), $mail->to))
            ->subject($mail->subject)
            ->text($mail->text);
        foreach ($mail->attachments as $file) {
            $email->attach($file->bytes, $file->name, $file->mediaType);
        }
        $raw = rtrim(strtr(base64_encode($email->toString()), '+/', '-_'), '=');
        $answer = $this->call('POST', '/messages/send', ['json' => ['raw' => $raw]]);
        if ($answer instanceof NotConnected) {
            return $answer;
        }

        return new SentMail(Json::string(self::ok($answer, 'send'), 'id'));
    }

    /**
     * A message in full; not found for an id Gmail does not know (or one that is no Gmail id).
     *
     * @return array<array-key, mixed>|MessageNotFound|NotConnected
     */
    private function full(string $id): array|MessageNotFound|NotConnected
    {
        if (preg_match(self::MESSAGE_ID, $id) !== 1) {
            return new MessageNotFound($id);
        }
        $answer = $this->call('GET', '/messages/' . $id, ['query' => ['format' => 'full']]);
        if ($answer instanceof NotConnected) {
            return $answer;
        }
        if ($answer[0] === 404 || $answer[0] === 400) {
            return new MessageNotFound($id);
        }

        return self::ok($answer, 'message');
    }

    /**
     * The label names by id; read again when a label asked for is not known yet (made since).
     *
     * @param list<string> $needed
     * @return array<string, string>|NotConnected
     */
    private function labelNames(array $needed): array|NotConnected
    {
        if ($this->labels !== null && array_diff($needed, array_keys($this->labels)) === []) {
            return $this->labels;
        }

        return $this->readLabels();
    }

    /**
     * The label ids of the names given, matched as Gmail matches names (without regard to case);
     * the labels read again when a name is not known yet (made since).
     *
     * @param list<non-empty-string> $names
     * @return list<string>|LabelNotFound|NotConnected
     */
    private function labelIds(array $names): array|LabelNotFound|NotConnected
    {
        if ($names === []) {
            return [];
        }
        $ids = $this->labels === null ? null : self::idsByName($names, $this->labels);
        if ($ids === null || $ids instanceof LabelNotFound) {
            $labels = $this->readLabels();
            if ($labels instanceof NotConnected) {
                return $labels;
            }
            $ids = self::idsByName($names, $labels);
        }

        return $ids;
    }

    /**
     * @param list<non-empty-string> $names
     * @param array<string, string> $labels label id → name
     * @return list<string>|LabelNotFound
     */
    private static function idsByName(array $names, array $labels): array|LabelNotFound
    {
        $byName = [];
        foreach ($labels as $id => $name) {
            $byName[strtolower($name)] = $id;
        }
        $ids = [];
        foreach ($names as $name) {
            $id = $byName[strtolower($name)] ?? null;
            if ($id === null) {
                return new LabelNotFound($name);
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * Every label of the mailbox, kept for the next calls.
     *
     * @return array<string, string>|NotConnected label id → name
     */
    private function readLabels(): array|NotConnected
    {
        $answer = $this->call('GET', '/labels');
        if ($answer instanceof NotConnected) {
            return $answer;
        }
        $labels = [];
        foreach (Json::objects(self::ok($answer, 'labels'), 'labels') as $label) {
            $labels[Json::string($label, 'id')] = Json::string($label, 'name');
        }

        return $this->labels = $labels;
    }

    /**
     * A call with the connection's access token: its status and JSON body.
     *
     * @param array<string, mixed> $options
     * @return array{int, array<array-key, mixed>}|NotConnected
     */
    private function call(string $method, string $path, array $options = []): array|NotConnected
    {
        try {
            $token = $this->connections->credential(self::PROVIDER)->accessToken;
        } catch (NoCredential $missing) {
            return new NotConnected($missing->reason);
        } catch (ConnectionsUnavailable $exception) {
            throw new GmailDown('connections did not answer for Gmail', 0, $exception);
        }
        if ($token === null) {
            return new NotConnected('not_connected');
        }
        try {
            $response = $this->http->request($method, self::API . $path, [
                ...$options,
                'headers' => ['Authorization' => "Bearer $token", 'Accept' => 'application/json'],
                'timeout' => 30,
            ]);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $exception) {
            throw new GmailDown("Gmail did not answer ($method $path)", 0, $exception);
        }
        try {
            $body = $content === '' ? [] : json_decode($content, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new GmailDown("Gmail answered $status with no JSON ($method $path)", 0, $exception);
        }
        $body = is_array($body) ? $body : [];
        if ($status === 401) {
            $this->connections->forget(self::PROVIDER);
            throw new GmailDown('Gmail refused the access token: asked for anew next time');
        }
        if ($status === 403 && str_contains($content, 'insufficientPermissions')) {
            return new NotConnected('missing_scope');
        }

        return [$status, $body];
    }

    /**
     * The body of a 200 answer; any other status throws.
     *
     * @param array{int, array<array-key, mixed>} $answer
     * @return array<array-key, mixed>
     */
    private static function ok(array $answer, string $what): array
    {
        if ($answer[0] !== 200) {
            $error = Json::object($answer[1], 'error');
            $message = is_string($error['message'] ?? null) ? $error['message'] : '';
            throw new GmailDown("Gmail answered $answer[0] to $what" . ($message === '' ? '' : ": $message"));
        }

        return $answer[1];
    }

    /** @param array<array-key, mixed> $body */
    private static function historyId(array $body): HistoryId
    {
        return HistoryId::from(Json::string($body, 'historyId'))
            ?? throw new RuntimeException('Gmail answered without a history id');
    }
}
