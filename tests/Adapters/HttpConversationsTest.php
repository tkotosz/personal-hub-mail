<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\Address;
use App\Domain\AttachmentInfo;
use App\Domain\ChangedConversations;
use App\Domain\Conversation;
use App\Domain\ConversationBatch;
use App\Domain\ConversationChange;
use App\Domain\ConversationMessage;
use App\Domain\ConversationNotFound;
use App\Domain\FullConversation;
use App\Domain\InvalidChange;
use App\Domain\InvalidLabelName;
use App\Domain\Label;
use App\Domain\LabelCount;
use App\Domain\LabelExists;
use App\Domain\LabelName;
use App\Domain\LabelNotFound;
use App\Domain\NotConnected;
use App\Domain\Unsubscribe;
use App\Domain\UnsubscribeWay;
use App\Infrastructure\Google\GmailApi;
use App\Infrastructure\Google\GmailToken;
use App\Infrastructure\Google\HttpConversations;
use App\Tests\Doubles\ArrayMemory;
use App\Tests\Doubles\SettableClock;
use LogicException;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;
use function Safe\preg_match_all;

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
    /** @var list<string> the body of each, '' without one */
    private array $bodies = [];
    /** @var list<int> how many conversations each batch request asked for */
    private array $batches = [];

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

    public function testCardsAreReadFifteenInARequest(): void
    {
        $ids = array_map(static fn (int $i): string => "c$i", range(1, 40));
        $answers = ['GET /threads?maxResults=50' => [200, [
            'threads' => array_map(static fn (string $id): array => ['id' => $id], $ids),
        ]]];
        foreach ($ids as $id) {
            $answers["GET /threads/$id" . self::CARD] = [200, [
                'id' => $id,
                'messages' => [self::message('m', [], [])],
            ]];
        }

        $batch = $this->gmail($answers)->search('', [], [], 40);

        self::assertInstanceOf(ConversationBatch::class, $batch);
        self::assertSame($ids, array_column($batch->conversations, 'id'));
        self::assertSame([15, 15, 10], $this->batches);
    }

    public function testWhatGmailRefusesInABatchIsAskedAgainAlone(): void
    {
        $one = static fn (string $id): array => [200, ['id' => $id, 'messages' => [self::message('m', [], [])]]];
        $gmail = $this->gmail([
            'GET /threads?maxResults=50' => [200, ['threads' => [['id' => 'c1'], ['id' => 'c2'], ['id' => 'c3']]]],
            'GET /threads/c1' . self::CARD => $one('c1'),
            'GET /threads/c2' . self::CARD => $one('c2'),
            'BATCHED /threads/c2' . self::CARD => [429, ['error' => ['message' => 'Too many concurrent requests']]],
            'GET /threads/c3' . self::CARD => $one('c3'),
        ]);

        $batch = $gmail->search('', [], [], 15);

        self::assertInstanceOf(ConversationBatch::class, $batch);
        self::assertSame(['c1', 'c2', 'c3'], array_column($batch->conversations, 'id'));
        self::assertSame('GET /threads/c2' . self::CARD, $this->calls[4]);
        self::assertCount(5, $this->calls);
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

    public function testAConversationsStepsFollowOneAnother(): void
    {
        $gmail = $this->gmail([
            'POST /threads/c2/untrash' => [200, []],
            'POST /threads/c1/modify' => [200, []],
            'POST /threads/c2/modify' => [200, []],
            'POST /threads/c1/trash' => [200, []],
            'POST /threads/c3/trash' => [200, []],
        ]);

        self::assertEquals(new ChangedConversations([]), $gmail->change([
            self::change('c1', [], ['UNREAD'], true),
            self::change('c2', ['INBOX', 'UNREAD'], [], false),
            self::change('c3', [], [], true),
        ]));
        self::assertSame([
            'POST /threads/c2/untrash',
            'POST /threads/c1/modify',
            'POST /threads/c2/modify',
            'POST /threads/c1/trash',
            'POST /threads/c3/trash',
        ], $this->calls);
        self::assertSame([
            '{"addLabelIds":[],"removeLabelIds":["UNREAD"]}',
            '{"addLabelIds":["INBOX","UNREAD"],"removeLabelIds":[]}',
        ], array_values(array_filter($this->bodies, static fn (string $body): bool => $body !== '')));
    }

    public function testAConversationRefusedGoesNoFurtherAndTheOthersDo(): void
    {
        $gmail = $this->gmail([
            'POST /threads/c1/modify' => [429, []],
            'POST /threads/c2/modify' => [200, []],
            'POST /threads/c2/trash' => [404, []],
            'POST /threads/c3/modify' => [200, []],
        ]);

        self::assertEquals(new ChangedConversations(['c1', 'c2']), $gmail->change([
            self::change('c1', [], ['UNREAD'], true),
            self::change('c2', [], ['UNREAD'], true),
            self::change('c3', [], ['UNREAD'], null),
        ]));
    }

    public function testOneLostAnswerFailsItsOwnConversationOnly(): void
    {
        $http = new MockHttpClient(static fn (string $method, string $url): MockResponse => match (true) {
            str_starts_with($url, 'http://connections:8080/') => self::token(),
            str_contains($url, '/c1/') => new MockResponse('', ['error' => 'connection reset']),
            default => new MockResponse('{}'),
        });

        self::assertEquals(new ChangedConversations(['c1']), self::adapter($http)->change([
            self::change('c1', [], ['INBOX'], null),
            self::change('c2', [], ['INBOX'], null),
        ]));
    }

    public function testARefusedTokenIsAFailureOfAll(): void
    {
        $gmail = $this->gmail(['POST /threads/c1/modify' => [401, []]]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('Gmail refused the access token: asked for anew next time');
        $gmail->change([self::change('c1', [], ['INBOX'], null)]);
    }

    public function testALabelIsMade(): void
    {
        $gmail = $this->gmail(['POST /labels' => [200, ['id' => 'Label_9', 'name' => 'Later']]]);

        self::assertEquals(new Label('Label_9', 'Later'), $gmail->makeLabel(self::labelName('Later')));
        self::assertSame(
            ['{"name":"Later","labelListVisibility":"labelShow","messageListVisibility":"show"}'],
            $this->bodies,
        );
    }

    public function testALabelThatIsThereAlready(): void
    {
        $gmail = $this->gmail(['POST /labels' => [409, ['error' => ['message' => 'Label name exists']]]]);

        self::assertEquals(new LabelExists('Later'), $gmail->makeLabel(self::labelName('Later')));
    }

    public function testTheWayOutIsReadFromTheMail(): void
    {
        $gmail = $this->gmail([
            'GET /threads/c1' . self::CARD => [200, ['id' => 'c1', 'messages' => [self::message('m1', [], [
                'List-Unsubscribe' => '<https://a.example/u>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ])]]],
            'GET /threads/c2' . self::CARD => [200, ['id' => 'c2', 'messages' => [self::message('m2', [], [])]]],
            'GET /threads/c9' . self::CARD => [404, []],
        ]);

        self::assertEquals(new Unsubscribe(UnsubscribeWay::OneClick, 'https://a.example/u'), $gmail->wayOut('c1'));
        self::assertNull($gmail->wayOut('c2'));
        self::assertEquals(new ConversationNotFound('c9'), $gmail->wayOut('c9'));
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

    /**
     * @param list<string> $add
     * @param list<string> $remove
     */
    private static function change(string $id, array $add, array $remove, ?bool $trash): ConversationChange
    {
        $change = ConversationChange::from($id, $add, $remove, $trash);

        return $change instanceof InvalidChange ? throw new LogicException($change->reason) : $change;
    }

    private static function labelName(string $name): LabelName
    {
        $label = LabelName::from($name);

        return $label instanceof InvalidLabelName ? throw new LogicException($label->reason) : $label;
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
            new GmailApi($http, new GmailToken(
                new Connections($http, 'mail.token', new SettableClock()),
                new ArrayMemory(),
                new SettableClock(),
            )),
        );
    }

    /**
     * A batch request answered as Gmail documents it: a complete HTTP answer in each part, in the
     * calls' order. `BATCHED path` is what a path answers here when it differs from asked alone.
     *
     * @param array<string, array{int, array<string, mixed>}> $answers
     */
    private function batch(string $body, array $answers): MockResponse
    {
        preg_match_all('#^GET /gmail/v1/users/me(\S+)\r$#m', $body, $found);
        $paths = $found[1];
        $this->batches[] = count($paths);
        $parts = '';
        foreach ($paths as $path) {
            $this->calls[] = "GET $path";
            $this->bodies[] = '';
            [$status, $answer] = $answers["BATCHED $path"] ?? $answers["GET $path"]
                ?? throw new LogicException("Gmail was not expected to be asked: $path");
            $parts .= "--batch_x\r\nContent-Type: application/http\r\n\r\nHTTP/1.1 $status Some\r\n"
                . "Content-Type: application/json; charset=UTF-8\r\nVary: Origin\r\n\r\n"
                . json_encode($answer, JSON_PRETTY_PRINT) . "\r\n";
        }

        return new MockResponse("$parts--batch_x--\r\n", [
            'response_headers' => ['content-type: multipart/mixed; boundary=batch_x'],
        ]);
    }

    /** @param array<string, array{int, array<string, mixed>}> $answers by "METHOD path?query" after users/me */
    private function gmail(array $answers): HttpConversations
    {
        $answer = function (string $method, string $url, array $options) use ($answers): MockResponse {
            if (str_starts_with($url, 'http://connections:8080/')) {
                return self::token();
            }
            if ($url === 'https://gmail.googleapis.com/batch/gmail/v1') {
                return $this->batch(is_string($options['body'] ?? null) ? $options['body'] : '', $answers);
            }
            $key = $method . ' ' . substr($url, strlen(self::API));
            $this->calls[] = $key;
            $this->bodies[] = is_string($options['body'] ?? null) ? $options['body'] : '';
            [$status, $body] = $answers[$key]
                ?? throw new LogicException("Gmail was not expected to be asked: $key");

            return new MockResponse(json_encode($body), ['http_code' => $status]);
        };

        return self::adapter(new MockHttpClient($answer));
    }
}
