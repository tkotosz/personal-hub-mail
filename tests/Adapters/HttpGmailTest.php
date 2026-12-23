<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\Address;
use App\Domain\AttachmentContent;
use App\Domain\AttachmentInfo;
use App\Domain\AttachmentNotFound;
use App\Domain\EmailAddress;
use App\Domain\FileContent;
use App\Domain\HistoryChanges;
use App\Domain\HistoryExpired;
use App\Domain\HistoryId;
use App\Domain\InvalidChange;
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
use App\Infrastructure\Google\GmailApi;
use App\Infrastructure\Google\GmailToken;
use App\Infrastructure\Google\HttpGmail;
use App\Tests\Doubles\ArrayMemory;
use App\Tests\Doubles\SettableClock;
use LogicException;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\base64_decode;
use function Safe\json_decode;
use function Safe\json_encode;

/**
 * The Gmail adapter against Gmail's documented answers (made-up messages), with the connections
 * service answering for the token: what it asks, and how it reads what comes back.
 */
final class HttpGmailTest extends TestCase
{
    private const string API = 'https://gmail.googleapis.com/gmail/v1/users/me';

    /** @var list<array{string, string, array<array-key, mixed>}> method, URL, options of each call to Gmail */
    private array $calls = [];

    public function testAWatchAnnouncesToTheTopicAndGivesItsPointAndExpiry(): void
    {
        $gmail = $this->gmail(['POST /watch' => [200, ['historyId' => '1234', 'expiration' => '1766390400123']]]);

        $watch = $gmail->watch();

        self::assertEquals(new WatchStarted(self::id('1234'), new DateTimeImmutable('2025-12-22T08:00:00Z')), $watch);
        self::assertSame('{"topicName":"projects\/example\/topics\/gmail-push"}', $this->calls[0][2]['body'] ?? null);
    }

    public function testNoWatchWithoutATopic(): void
    {
        $gmail = $this->gmail([], topic: '');

        self::assertEquals(new NotConnected('not_configured'), $gmail->watch());
        self::assertSame([], $this->calls);
    }

    public function testTheHistoryIsReadPageByPage(): void
    {
        $gmail = $this->gmail([
            'GET /history?startHistoryId=100&historyTypes=messageAdded&maxResults=500' => [200, [
                'history' => [
                    ['id' => '101', 'messagesAdded' => [
                        ['message' => ['id' => 'm1', 'threadId' => 't1', 'labelIds' => ['INBOX']]],
                    ]],
                    ['id' => '102', 'labelsAdded' => [['message' => ['id' => 'm1'], 'labelIds' => ['STARRED']]]],
                ],
                'nextPageToken' => 'p2',
                'historyId' => '110',
            ]],
            'GET /history?startHistoryId=100&historyTypes=messageAdded&maxResults=500&pageToken=p2' => [200, [
                'history' => [
                    ['id' => '103', 'messagesAdded' => [['message' => ['id' => 'm2', 'labelIds' => ['DRAFT']]]]],
                ],
                'historyId' => '111',
            ]],
        ]);

        $changes = $gmail->history(self::id('100'));

        self::assertInstanceOf(HistoryChanges::class, $changes);
        self::assertSame([['m1', ['INBOX']], ['m2', ['DRAFT']]], array_map(
            static fn ($m): array => [$m->id, $m->labelIds],
            $changes->added,
        ));
        self::assertSame('111', $changes->newest->asString());
    }

    public function testAHistoryGoneIs404(): void
    {
        $gmail = $this->gmail(['GET /history?startHistoryId=1&historyTypes=messageAdded&maxResults=500' => [404, [
            'error' => ['code' => 404, 'message' => 'Requested entity was not found.'],
        ]]]);

        self::assertInstanceOf(HistoryExpired::class, $gmail->history(self::id('1')));
    }

    public function testTheMailSinceATimeIsSearchedOldestFirst(): void
    {
        $search = 'GET /messages?q=after:1765785600%20-in:sent%20-in:drafts%20-in:chats&maxResults=500';
        $gmail = $this->gmail([$search => [200, [
            'messages' => [['id' => 'm2', 'threadId' => 't'], ['id' => 'm1', 'threadId' => 't']],
            'resultSizeEstimate' => 2,
        ]]]);

        $listed = $gmail->receivedSince(new DateTimeImmutable('2025-12-15T08:00:00Z'));

        self::assertIsArray($listed);
        self::assertSame(['m1', 'm2'], array_map(static fn ($m): string => $m->id, $listed));
    }

    public function testAMessageIsReadWithItsLabelNamesAttachmentsAndText(): void
    {
        $gmail = $this->gmail([
            'GET /messages/m1?format=full' => [200, self::message()],
            'GET /labels' => [200, ['labels' => [
                ['id' => 'INBOX', 'name' => 'INBOX', 'type' => 'system'],
                ['id' => 'Label_7', 'name' => 'Bills', 'type' => 'user'],
            ]]],
        ]);

        $message = $gmail->message('m1');

        self::assertEquals(new MailMessage(
            'm1',
            't1',
            new Address('ada@example.org', 'Ada Lovelace'),
            [new Address('owner@example.org'), new Address('bea@example.org', 'Bea')],
            'Számla',
            new DateTimeImmutable('2025-12-15T08:00:00Z'),
            ['INBOX', 'Bills'],
            [new AttachmentInfo('bill.pdf', 'application/pdf', 5)],
            "Pay by Friday\n",
        ), $message);
    }

    public function testALabelMadeSinceTheLastReadIsNamed(): void
    {
        $labelLists = [
            [['id' => 'INBOX', 'name' => 'INBOX']],
            [['id' => 'INBOX', 'name' => 'INBOX'], ['id' => 'Label_7', 'name' => 'Bills']],
        ];
        $first = self::message();
        $first['labelIds'] = ['INBOX'];
        $gmail = $this->gmail([
            'GET /messages/m0?format=full' => [200, ['id' => 'm0', ...array_diff_key($first, ['id' => 1])]],
            'GET /messages/m1?format=full' => [200, self::message()],
            'GET /labels' => static function () use (&$labelLists): array {
                return [200, ['labels' => array_shift($labelLists) ?? []]];
            },
        ]);

        $gmail->message('m0');
        $read = $gmail->message('m1');

        self::assertInstanceOf(MailMessage::class, $read);
        self::assertSame(['INBOX', 'Bills'], $read->labels);
    }

    public function testAMessageNotAsDocumentedIsUnreadable(): void
    {
        $message = self::message();
        $message['internalDate'] = 'yesterday';
        $gmail = $this->gmail([
            'GET /messages/m1?format=full' => [200, $message],
            'GET /labels' => [200, ['labels' => []]],
        ]);

        self::assertEquals(new UnreadableMessage('m1'), $gmail->message('m1'));
    }

    public function testAnHtmlOnlyMessageIsMadePlainText(): void
    {
        $message = self::message();
        $message['payload'] = [
            'mimeType' => 'text/html',
            'headers' => [['name' => 'Content-Type', 'value' => 'text/html; charset="ISO-8859-2"']],
            'body' => ['data' => self::base64url("<style>p{}</style><p>Fizet&eacute;s</p><p>p\xE9nteken</p>")],
        ];
        $gmail = $this->gmail([
            'GET /messages/m1?format=full' => [200, $message],
            'GET /labels' => [200, ['labels' => []]],
        ]);

        $read = $gmail->message('m1');

        self::assertInstanceOf(MailMessage::class, $read);
        self::assertSame("Fizetés\npénteken", $read->text);
    }

    public function testUtf8LabelledAsLatin2IsKeptAsItIs(): void
    {
        $message = self::message();
        $message['payload'] = [
            'mimeType' => 'text/plain',
            'headers' => [['name' => 'Content-Type', 'value' => 'text/plain; charset="iso-8859-2"']],
            'body' => ['data' => self::base64url('Tisztelt Ügyfelünk! Számlája elkészült.')],
        ];
        $gmail = $this->gmail([
            'GET /messages/m1?format=full' => [200, $message],
            'GET /labels' => [200, ['labels' => []]],
        ]);

        $read = $gmail->message('m1');

        self::assertInstanceOf(MailMessage::class, $read);
        self::assertSame('Tisztelt Ügyfelünk! Számlája elkészült.', $read->text);
    }

    public function testAMessageGmailDoesNotKnowIsNotFound(): void
    {
        $gmail = $this->gmail(['GET /messages/nope?format=full' => [404, ['error' => ['code' => 404]]]]);

        self::assertEquals(new MessageNotFound('nope'), $gmail->message('nope'));
        self::assertEquals(new MessageNotFound('../labels'), $gmail->message('../labels'), 'no Gmail id: not asked');
        self::assertCount(1, $this->calls);
    }

    public function testAnAttachmentIsFetchedByItsId(): void
    {
        $gmail = $this->gmail([
            'GET /messages/m1?format=full' => [200, self::message()],
            'GET /messages/m1/attachments/att-1' => [200, ['size' => 5, 'data' => self::base64url('%PDF!')]],
        ]);

        self::assertEquals(
            new AttachmentContent(
                'bill.pdf',
                'application/pdf',
                '%PDF!',
                new DateTimeImmutable('2025-12-15T08:00:00Z'),
            ),
            $gmail->attachment('m1', 'bill.pdf'),
        );
        self::assertEquals(new AttachmentNotFound('m1', 'other.pdf'), $gmail->attachment('m1', 'other.pdf'));
    }

    public function testMailIsSentFromTheOwnersAddressAsMime(): void
    {
        $gmail = $this->gmail([
            'GET /profile' => [200, ['emailAddress' => 'owner@example.org', 'historyId' => '5']],
            'POST /messages/send' => [200, ['id' => 's1', 'threadId' => 't', 'labelIds' => ['SENT']]],
        ]);

        $sent = $gmail->send(new OutgoingMail(
            [EmailAddress::from('bea@example.org') ?? throw new LogicException()],
            'Statement',
            'See attached',
            [new FileContent('statement.pdf', 'application/pdf', '%PDF statement')],
        ));

        self::assertEquals(new SentMail('s1'), $sent);
        $sentBody = $this->calls[1][2]['body'] ?? null;
        self::assertIsString($sentBody);
        $body = json_decode($sentBody, true);
        self::assertIsArray($body);
        self::assertIsString($body['raw'] ?? null);
        $mime = base64_decode(strtr($body['raw'], '-_', '+/'), true);
        self::assertStringContainsString('From: owner@example.org', $mime);
        self::assertStringContainsString('To: bea@example.org', $mime);
        self::assertStringContainsString('Subject: Statement', $mime);
        self::assertStringContainsString('See attached', $mime);
        self::assertStringContainsString('filename=statement.pdf', $mime);
    }

    public function testAnUpdateChangesTheMessagesLabelsByIdAndGivesTheirNames(): void
    {
        $gmail = $this->gmail([
            'GET /labels' => [200, ['labels' => self::labels()]],
            'POST /messages/m1/modify' => [200, ['id' => 'm1', 'threadId' => 't1', 'labelIds' => [
                'CATEGORY_UPDATES',
                'Label_7',
            ]]],
        ]);

        $updated = $gmail->update('m1', self::change(false, true, ['bills']));

        self::assertEquals(new UpdatedMessage('m1', ['CATEGORY_UPDATES', 'Bills']), $updated);
        self::assertSame(
            '{"addLabelIds":["Label_7"],"removeLabelIds":["INBOX","UNREAD"]}',
            $this->calls[1][2]['body'] ?? null,
        );
    }

    public function testALabelMadeSinceTheLabelsWereReadIsFound(): void
    {
        $labelLists = [self::labels(), [...self::labels(), ['id' => 'Label_9', 'name' => 'Paid']]];
        $gmail = $this->gmail([
            'GET /labels' => static function () use (&$labelLists): array {
                return [200, ['labels' => array_shift($labelLists) ?? []]];
            },
            'POST /messages/m1/modify' => [200, ['id' => 'm1', 'labelIds' => ['Label_9']]],
        ]);

        $gmail->update('m1', self::change(false, null, []));
        $updated = $gmail->update('m1', self::change(null, null, ['Paid']));

        self::assertEquals(new UpdatedMessage('m1', ['Paid']), $updated);
    }

    public function testALabelThatDoesNotExistIsNotFoundAndNothingChanges(): void
    {
        $gmail = $this->gmail(['GET /labels' => [200, ['labels' => self::labels()]]]);

        self::assertEquals(new LabelNotFound('Paid'), $gmail->update('m1', self::change(null, null, ['Paid'])));
        self::assertCount(1, $this->calls);
    }

    public function testUpdatingAMessageGmailDoesNotKnowIsNotFound(): void
    {
        $gmail = $this->gmail([
            'GET /labels' => [200, ['labels' => self::labels()]],
            'POST /messages/m9/modify' => [404, ['error' => ['code' => 404, 'message' => 'Not Found']]],
        ]);

        self::assertEquals(new MessageNotFound('m9'), $gmail->update('m9', self::change(false, null, [])));
        self::assertEquals(new MessageNotFound('../x'), $gmail->update('../x', self::change(false, null, [])));
    }

    public function testAnUpdateWithoutTheModifyScopeIsNotConnected(): void
    {
        $gmail = $this->gmail([
            'GET /labels' => [200, ['labels' => self::labels()]],
            'POST /messages/m1/modify' => [403, ['error' => [
                'code' => 403,
                'errors' => [['reason' => 'insufficientPermissions']],
                'message' => 'Request had insufficient authentication scopes.',
            ]]],
        ]);

        self::assertEquals(new NotConnected('missing_scope'), $gmail->update('m1', self::change(false, null, [])));
    }

    public function testWithoutAGrantEveryCallIsNotConnected(): void
    {
        $gmail = $this->gmail([], connections: [409, ['error' => 'not_granted']]);

        self::assertEquals(new NotConnected('not_granted'), $gmail->currentHistoryId());
        self::assertSame([], $this->calls);
    }

    public function testAMissingScopeIsNotConnected(): void
    {
        $gmail = $this->gmail(['POST /messages/send' => [403, ['error' => [
            'code' => 403,
            'errors' => [['reason' => 'insufficientPermissions']],
            'message' => 'Request had insufficient authentication scopes.',
        ]]], 'GET /profile' => [200, ['emailAddress' => 'owner@example.org']]]);

        self::assertEquals(new NotConnected('missing_scope'), $gmail->send(new OutgoingMail(
            [EmailAddress::from('bea@example.org') ?? throw new LogicException()],
            'Hi',
            '',
            [],
        )));
    }

    public function testARefusedTokenThrowsAndIsAskedForAnew(): void
    {
        $gmail = $this->gmail(['GET /profile' => [401, ['error' => ['code' => 401]]]]);

        try {
            $gmail->currentHistoryId();
            self::fail('a refused token was taken');
        } catch (RuntimeException $refused) {
            self::assertStringContainsString('refused the access token', $refused->getMessage());
        }
        $this->expectException(RuntimeException::class);
        $gmail->currentHistoryId();
    }

    public function testAnotherErrorThrowsWithGmailsMessage(): void
    {
        $gmail = $this->gmail(['GET /profile' => [500, ['error' => ['code' => 500, 'message' => 'Backend Error']]]]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Gmail answered 500 to profile: Backend Error');
        $gmail->currentHistoryId();
    }

    /** @return list<array<string, string>> a mailbox's labels as Gmail lists them */
    private static function labels(): array
    {
        return [
            ['id' => 'INBOX', 'name' => 'INBOX', 'type' => 'system'],
            ['id' => 'UNREAD', 'name' => 'UNREAD', 'type' => 'system'],
            ['id' => 'CATEGORY_UPDATES', 'name' => 'CATEGORY_UPDATES', 'type' => 'system'],
            ['id' => 'Label_7', 'name' => 'Bills', 'type' => 'user'],
        ];
    }

    /** @param list<string> $add */
    private static function change(?bool $inbox, ?bool $read, array $add): LabelChange
    {
        $change = LabelChange::from($inbox, $read, $add, []);

        return $change instanceof InvalidChange ? throw new LogicException($change->reason) : $change;
    }

    /** @return array<string, mixed> a message as Gmail gives it with format=full */
    private static function message(): array
    {
        return [
            'id' => 'm1',
            'threadId' => 't1',
            'labelIds' => ['INBOX', 'Label_7'],
            'internalDate' => '1765785600000',
            'payload' => [
                'mimeType' => 'multipart/mixed',
                'filename' => '',
                'headers' => [
                    ['name' => 'From', 'value' => '"Ada Lovelace" <ada@example.org>'],
                    ['name' => 'To', 'value' => 'owner@example.org, Bea <bea@example.org>'],
                    ['name' => 'Subject', 'value' => '=?UTF-8?B?U3rDoW1sYQ==?='],
                ],
                'body' => ['size' => 0],
                'parts' => [
                    [
                        'partId' => '0',
                        'mimeType' => 'multipart/alternative',
                        'filename' => '',
                        'parts' => [
                            [
                                'mimeType' => 'text/plain',
                                'filename' => '',
                                'body' => ['data' => self::base64url("Pay by Friday\n")],
                            ],
                            [
                                'mimeType' => 'text/html',
                                'filename' => '',
                                'body' => ['data' => self::base64url('<p>Pay</p>')],
                            ],
                        ],
                    ],
                    [
                        'partId' => '1',
                        'mimeType' => 'application/pdf',
                        'filename' => 'bill.pdf',
                        'body' => ['attachmentId' => 'att-1', 'size' => 5],
                    ],
                ],
            ],
        ];
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function id(string $digits): HistoryId
    {
        return HistoryId::from($digits) ?? throw new LogicException();
    }

    /**
     * @param array<string, array{int, array<string, mixed>}|callable(): array{int, array<string, mixed>}> $answers by
     *     "METHOD path?query" after users/me (a callable for an answer that changes)
     * @param array{int, array<string, mixed>} $connections connections' answer for the token
     */
    private function gmail(
        array $answers,
        string $topic = 'projects/example/topics/gmail-push',
        array $connections = [200, [
            'kind' => 'oauth2',
            'accessToken' => 'token-1',
            'expiresAt' => '2099-01-01T00:00:00.000Z',
            'scopes' => [],
        ]],
    ): HttpGmail {
        /** @param array<string, mixed> $options */
        $answer = function (
            string $method,
            string $url,
            array $options
        ) use (
            $answers,
            $connections,
        ): MockResponse {
            if (str_starts_with($url, 'http://connections:8080/')) {
                return new MockResponse(json_encode($connections[1]), ['http_code' => $connections[0]]);
            }
            $this->calls[] = [$method, $url, $options];
            $key = $method . ' ' . substr($url, strlen(self::API));
            $answer = $answers[$key] ?? throw new LogicException("Gmail was not expected to be asked: $key");
            [$status, $body] = is_callable($answer) ? $answer() : $answer;

            return new MockResponse(json_encode($body), ['http_code' => $status]);
        };
        $http = new MockHttpClient($answer);

        return new HttpGmail(
            new GmailApi($http, new GmailToken(
                new Connections($http, 'mail.token', new SettableClock()),
                new ArrayMemory(),
                new SettableClock(),
            )),
            $topic,
        );
    }
}
