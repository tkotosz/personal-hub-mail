<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\Address;
use App\Domain\AttachmentInfo;
use App\Domain\Conversation;
use App\Domain\ConversationBatch;
use App\Domain\ConversationMessage;
use App\Domain\ConversationNotFound;
use App\Domain\FullConversation;
use App\Domain\Label;
use App\Domain\LabelCount;
use App\Domain\LabelNotFound;
use App\Domain\NotConnected;
use App\Domain\Unsubscribe;
use App\Domain\UnsubscribeWay;
use App\Infrastructure\Google\GmailApi;
use App\Infrastructure\Google\HttpConversations;
use App\Tests\Doubles\SettableClock;
use LogicException;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/**
 * The conversations' adapter against Gmail's documented answers (made-up mail), with the
 * connections service answering for the token: what it asks, and how it reads what comes back.
 */
final class HttpConversationsTest extends TestCase
{
    private const string API = 'https://gmail.googleapis.com/gmail/v1/users/me';
    private const string CARD = '?format=metadata&metadataHeaders=From&metadataHeaders=Subject'
        . '&metadataHeaders=List-Unsubscribe&metadataHeaders=List-Unsubscribe-Post'
        . '&fields=id,messages(id,labelIds,snippet,internalDate,payload(mimeType,headers))';

    /** @var list<string> "METHOD path?query" of each call to Gmail */
    private array $calls = [];

    public function testASearchGivesTheConversationsAsCards(): void
    {
        $gmail = $this->gmail([
            'GET /threads?maxResults=50&q=in%3Ainbox%20is%3Aunread&labelIds=Label_7&labelIds=Label_8' => [200, [
                'threads' => [['id' => 'c1'], ['id' => 'c2']],
            ]],
            'GET /threads/c1' . self::CARD => [200, ['id' => 'c1', 'messages' => [
                self::message('m1', ['INBOX'], ['Subject' => 'Trip', 'List-Unsubscribe' => '<https://a.example/u>']),
                self::message('m2', ['INBOX', 'UNREAD'], [
                    'From' => '"Ada Lovelace" <ada@example.org>',
                    'Subject' => '=?UTF-8?B?U3rDoW1sYQ==?=',
                ], 'multipart/mixed', 'Tom &amp; Bea&#39;s'),
            ]]],
            'GET /threads/c2' . self::CARD => [200, ['id' => 'c2', 'messages' => [self::message('m3', [], [])]]],
        ]);

        $time = new DateTimeImmutable('2025-12-15T08:00:00Z');
        self::assertEquals(new ConversationBatch([
            new Conversation(
                'c1',
                new Address('ada@example.org', 'Ada Lovelace'),
                'Számla',
                $time,
                "Tom & Bea's",
                2,
                true,
                ['INBOX', 'UNREAD'],
                new Unsubscribe(UnsubscribeWay::Web, 'https://a.example/u'),
            ),
            new Conversation('c2', null, '', $time, '', 1, false, [], null),
        ], false), $gmail->search('in:inbox is:unread', ['Label_7', 'Label_8'], [], 15));
    }

    public function testPagesAreReadUntilThereAreEnoughNotSeenBefore(): void
    {
        $gmail = $this->gmail([
            'GET /threads?maxResults=50' => [200, [
                'threads' => [['id' => 'c1'], ['id' => 'c2']],
                'nextPageToken' => 'p2',
            ]],
            'GET /threads?maxResults=50&pageToken=p2' => [200, [
                'threads' => [['id' => 'c3'], ['id' => 'c4']],
                'nextPageToken' => 'p3',
            ]],
            'GET /threads/c3' . self::CARD => [200, ['id' => 'c3', 'messages' => [self::message('m', [], [])]]],
        ]);

        $batch = $gmail->search('', [], ['c1', 'c2'], 1);

        self::assertInstanceOf(ConversationBatch::class, $batch);
        self::assertSame(['c3'], array_column($batch->conversations, 'id'));
        self::assertTrue($batch->more);
        self::assertCount(3, $this->calls);
    }

    public function testAConversationGoneOrNotAsDocumentedIsLeftOut(): void
    {
        $gmail = $this->gmail([
            'GET /threads?maxResults=50' => [200, ['threads' => [['id' => 'c1'], ['id' => 'c2'], ['id' => 'c3']]]],
            'GET /threads/c1' . self::CARD => [404, []],
            'GET /threads/c2' . self::CARD => [200, ['id' => 'c2', 'messages' => []]],
            'GET /threads/c3' . self::CARD => [200, ['id' => 'c3', 'messages' => [self::message('m', [], [])]]],
        ]);

        $batch = $gmail->search('', [], [], 15);

        self::assertInstanceOf(ConversationBatch::class, $batch);
        self::assertSame(['c3'], array_column($batch->conversations, 'id'));
    }

    public function testGmailRefusingOneOfThemIsAFailure(): void
    {
        $gmail = $this->gmail([
            'GET /threads?maxResults=50' => [200, ['threads' => [['id' => 'c1']]]],
            'GET /threads/c1' . self::CARD => [429, ['error' => ['message' => 'Too many requests']]],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Gmail answered 429 to thread: Too many requests');
        $gmail->search('', [], [], 15);
    }

    public function testAnErrorDoesNotNameWhatWasSearched(): void
    {
        $http = new MockHttpClient(static fn (string $method, string $url): MockResponse => str_starts_with(
            $url,
            'http://connections:8080/',
        ) ? self::token() : new MockResponse('<html>', ['http_code' => 502]));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Gmail answered 502 with no JSON (GET /threads)');
        self::adapter($http)->estimate('from:ada', []);
    }

    public function testAConversationInFullIsNewestFirst(): void
    {
        $plain = self::message('m1', [], ['Subject' => 'Trip'], 'text/plain');
        $plain['payload']['body'] = ['data' => self::base64url('Shall we?')];
        $html = self::message('m2', ['INBOX'], [
            'From' => 'ada@example.org',
            'To' => 'owner@example.org',
            'Cc' => 'Bea <bea@example.org>',
            'Subject' => 'Re: Trip',
        ], 'multipart/mixed');
        $html['payload']['parts'] = [
            ['mimeType' => 'text/plain', 'filename' => '', 'body' => ['data' => self::base64url('Hi')]],
            ['mimeType' => 'text/html', 'filename' => '', 'body' => ['data' => self::base64url('<p>Hi</p>')]],
            ['mimeType' => 'application/pdf', 'filename' => 'plan.pdf', 'body' => ['attachmentId' => 'a', 'size' => 5]],
        ];
        $gmail = $this->gmail(['GET /threads/c1?format=full' => [200, ['id' => 'c1', 'messages' => [$plain, $html]]]]);

        $time = new DateTimeImmutable('2025-12-15T08:00:00Z');
        self::assertEquals(new FullConversation('c1', 'Re: Trip', [
            new ConversationMessage(
                'm2',
                new Address('ada@example.org'),
                [new Address('owner@example.org')],
                [new Address('bea@example.org', 'Bea')],
                $time,
                '',
                '<p>Hi</p>',
                null,
                [new AttachmentInfo('plan.pdf', 'application/pdf', 5)],
            ),
            new ConversationMessage('m1', null, [], [], $time, '', null, 'Shall we?', []),
        ]), $gmail->conversation('c1'));
    }

    public function testAConversationThatIsNotThereIsNotFound(): void
    {
        $gmail = $this->gmail(['GET /threads/c9?format=full' => [404, []]]);

        self::assertEquals(new ConversationNotFound('c9'), $gmail->conversation('c9'));
        self::assertEquals(new ConversationNotFound('../labels'), $gmail->conversation('../labels'));
        self::assertCount(1, $this->calls);
    }

    public function testTheEstimateIsAskedForWithoutReadingAnyConversation(): void
    {
        $gmail = $this->gmail(['GET /threads?maxResults=1&q=older_than%3A30d' => [200, ['resultSizeEstimate' => 120]]]);

        self::assertSame(120, $gmail->estimate('older_than:30d', []));
    }

    public function testTheOwnersLabelsAreListedByName(): void
    {
        $gmail = $this->gmail(['GET /labels' => [200, ['labels' => [
            ['id' => 'INBOX', 'name' => 'INBOX', 'type' => 'system'],
            ['id' => 'Label_2', 'name' => 'later', 'type' => 'user'],
            ['id' => 'Label_1', 'name' => 'Bills', 'type' => 'user'],
        ]]]]);

        self::assertEquals([new Label('Label_1', 'Bills'), new Label('Label_2', 'later')], $gmail->labels());
    }

    public function testALabelIsCounted(): void
    {
        $gmail = $this->gmail([
            'GET /labels/INBOX' => [200, ['id' => 'INBOX', 'threadsTotal' => 40, 'threadsUnread' => 3]],
            'GET /labels/Label_9' => [404, []],
        ]);

        self::assertEquals(new LabelCount(40, 3), $gmail->count('INBOX'));
        self::assertEquals(new LabelNotFound('Label_9'), $gmail->count('Label_9'));
        self::assertEquals(new LabelNotFound('a/b'), $gmail->count('a/b'));
    }

    public function testWithoutAConnectionNothingIsAskedOfGmail(): void
    {
        $http = new MockHttpClient(static fn (string $method, string $url): MockResponse => str_starts_with(
            $url,
            'http://connections:8080/',
        )
            ? new MockResponse(json_encode(['error' => 'not_granted']), ['http_code' => 409])
            : throw new LogicException('Gmail was asked'));

        self::assertEquals(new NotConnected('not_granted'), self::adapter($http)->search('', [], [], 15));
    }

    /**
     * @param list<string> $labels
     * @param array<string, string> $headers
     * @return array{
     *     id: string,
     *     labelIds: list<string>,
     *     snippet: string,
     *     internalDate: string,
     *     payload: array<string, mixed>,
     * }
     */
    private static function message(
        string $id,
        array $labels,
        array $headers,
        string $type = 'text/html',
        string $preview = '',
    ): array {
        return [
            'id' => $id,
            'labelIds' => $labels,
            'snippet' => $preview,
            'internalDate' => '1765785600000',
            'payload' => ['mimeType' => $type, 'headers' => array_map(
                static fn (string $name, string $value): array => ['name' => $name, 'value' => $value],
                array_keys($headers),
                $headers,
            )],
        ];
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function token(): MockResponse
    {
        return new MockResponse(json_encode([
            'kind' => 'oauth2',
            'accessToken' => 'token-1',
            'expiresAt' => '2099-01-01T00:00:00.000Z',
            'scopes' => [],
        ]));
    }

    private static function adapter(MockHttpClient $http): HttpConversations
    {
        return new HttpConversations(
            new GmailApi($http, new Connections($http, 'mail.token', new SettableClock())),
        );
    }

    /** @param array<string, array{int, array<string, mixed>}> $answers by "METHOD path?query" after users/me */
    private function gmail(array $answers): HttpConversations
    {
        return self::adapter(new MockHttpClient(function (string $method, string $url) use ($answers): MockResponse {
            if (str_starts_with($url, 'http://connections:8080/')) {
                return self::token();
            }
            $key = $method . ' ' . substr($url, strlen(self::API));
            $this->calls[] = $key;
            [$status, $body] = $answers[$key]
                ?? throw new LogicException("Gmail was not expected to be asked: $key");

            return new MockResponse(json_encode($body), ['http_code' => $status]);
        }));
    }
}
