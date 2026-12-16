<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\GetMessage\Data\MessageQuery;
use App\Application\GetMessage\GetMessage;
use App\Application\SaveAttachment\Data\AttachmentToSave;
use App\Application\SaveAttachment\SaveAttachment;
use App\Application\SendMail\Data\MailToSend;
use App\Application\SendMail\SendMail;
use App\Application\ShowStatus\Data\MailStatus;
use App\Application\ShowStatus\Data\StatusQuery;
use App\Application\ShowStatus\ReadModel\AnnouncedMessage;
use App\Application\ShowStatus\ShowStatus;
use App\Application\UpdateMessage\Data\MessageUpdate;
use App\Application\UpdateMessage\UpdateMessage;
use App\Application\WatchMailbox\Data\Watched;
use App\Application\WatchMailbox\Data\WatchRequest;
use App\Application\WatchMailbox\WatchMailbox;
use App\Domain\Address;
use App\Domain\AttachmentInfo;
use App\Domain\AttachmentNotFound;
use App\Domain\FileNotFound;
use App\Domain\HistoryId;
use App\Domain\InvalidChange;
use App\Domain\InvalidMail;
use App\Domain\LabelNotFound;
use App\Domain\Mailbox;
use App\Domain\MailMessage;
use App\Domain\MessageNotFound;
use App\Domain\NotConnected;
use App\Domain\SavedFile;
use App\Domain\SentMail;
use App\Domain\UpdatedMessage;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases. It checks
 * the endpoint's own work: the arguments made into the use cases' commands, and each result and
 * error answered in GraphQL's shape (data, user errors, null, GraphQL errors).
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    public function testTheStatusIsAnsweredWithTheMessagesAnnouncedLast(): void
    {
        $status = StandIn::giving(new MailStatus(
            new Mailbox(
                historyId: HistoryId::from('1000'),
                lastNotificationAt: new DateTimeImmutable('2026-12-15T08:00:00.250Z'),
                watchedAt: new DateTimeImmutable('2026-12-15T07:00:00Z'),
                watchExpiresAt: new DateTimeImmutable('2026-12-22T07:00:00Z'),
                gaps: 2,
                problem: 'not_granted',
                problemAt: new DateTimeImmutable('2026-12-15T07:30:00Z'),
            ),
            [
                new AnnouncedMessage(
                    'm2',
                    new DateTimeImmutable('2026-12-15T07:59:00Z'),
                    new DateTimeImmutable('2026-12-15T08:00:01Z'),
                ),
                new AnnouncedMessage(
                    'm1',
                    new DateTimeImmutable('2026-12-15T07:58:00Z'),
                    new DateTimeImmutable('2026-12-15T07:58:02Z'),
                ),
            ],
        ));

        $answer = self::send(
            self::query('{ mailStatus { problem problemAt watchedAt watchExpiresAt lastNotificationAt lastReadAt gaps '
                . 'recentMessages(first: 1) { messageId receivedAt announcedAt gmailUrl } } }'),
            [ShowStatus::class => $status],
        );

        self::assertEquals(new StatusQuery(50), $status->received());
        self::assertSame(['data' => ['mailStatus' => [
            'problem' => 'NOT_GRANTED',
            'problemAt' => '2026-12-15T07:30:00.000Z',
            'watchedAt' => '2026-12-15T07:00:00.000Z',
            'watchExpiresAt' => '2026-12-22T07:00:00.000Z',
            'lastNotificationAt' => '2026-12-15T08:00:00.250Z',
            'lastReadAt' => null,
            'gaps' => 2,
            'recentMessages' => [[
                'messageId' => 'm2',
                'receivedAt' => '2026-12-15T07:59:00.000Z',
                'announcedAt' => '2026-12-15T08:00:01.000Z',
                'gmailUrl' => 'https://mail.google.com/mail/u/0/#all/m2',
            ]],
        ]]], Responses::json($answer));
    }

    public function testAMessageIsAnswered(): void
    {
        $get = StandIn::giving(new MailMessage(
            '18c1f2a3b4',
            't1',
            new Address('ada@example.org', 'Ada'),
            [new Address('owner@example.org')],
            'Your bill',
            new DateTimeImmutable('2026-12-15T07:59:00Z'),
            ['INBOX', 'Bills'],
            [new AttachmentInfo('bill.pdf', 'application/pdf', 1234)],
            'Pay by Friday',
        ));

        $answer = self::send(self::query(
            'query($id: String!) { mailMessage(messageId: $id) { messageId from { address name } to { address name } '
            . 'subject labels attachments { name mimeType size } text } }',
            ['id' => '18c1f2a3b4'],
        ), [GetMessage::class => $get]);

        self::assertEquals(new MessageQuery('18c1f2a3b4'), $get->received());
        self::assertSame(['data' => ['mailMessage' => [
            'messageId' => '18c1f2a3b4',
            'from' => ['address' => 'ada@example.org', 'name' => 'Ada'],
            'to' => [['address' => 'owner@example.org', 'name' => null]],
            'subject' => 'Your bill',
            'labels' => ['INBOX', 'Bills'],
            'attachments' => [['name' => 'bill.pdf', 'mimeType' => 'application/pdf', 'size' => 1234]],
            'text' => 'Pay by Friday',
        ]]], Responses::json($answer));
    }

    public function testAMessageNotFoundIsNull(): void
    {
        $answer = self::send(
            self::query('{ mailMessage(messageId: "x") { messageId } }'),
            [GetMessage::class => StandIn::giving(new MessageNotFound('x'))],
        );

        self::assertSame(['data' => ['mailMessage' => null]], Responses::json($answer));
    }

    public function testNoConnectionWhenReadingAMessageIsAGraphQLError(): void
    {
        $json = Responses::json(self::send(
            self::query('{ mailMessage(messageId: "x") { messageId } }'),
            [GetMessage::class => StandIn::giving(new NotConnected('not_granted'))],
        ));

        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testAnAttachmentSavedIsItsFile(): void
    {
        $save = StandIn::giving(new SavedFile('f1', 'mail/attachments/2026-12/m1/bill.pdf'));

        $answer = self::send(self::query(
            'mutation { saveMailAttachment(input: {messageId: "m1", name: "bill.pdf"}) '
            . '{ fileId path userErrors { code } } }',
        ), [SaveAttachment::class => $save]);

        self::assertEquals(new AttachmentToSave('m1', 'bill.pdf'), $save->received());
        self::assertSame(['data' => ['saveMailAttachment' => [
            'fileId' => 'f1',
            'path' => 'mail/attachments/2026-12/m1/bill.pdf',
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testAnAttachmentNotFoundIsAUserError(): void
    {
        $answer = self::send(self::query(
            'mutation { saveMailAttachment(input: {messageId: "m1", name: "x"}) { fileId userErrors { path code } } }',
        ), [SaveAttachment::class => StandIn::giving(new AttachmentNotFound('m1', 'x'))]);

        self::assertSame(['data' => ['saveMailAttachment' => [
            'fileId' => null,
            'userErrors' => [['path' => ['input', 'name'], 'code' => 'NOT_FOUND']],
        ]]], Responses::json($answer));
    }

    public function testMailToSendIsTheCommand(): void
    {
        $send = StandIn::giving(new SentMail('s1'));

        $answer = self::send(self::query(
            'mutation { sendMail(input: {to: ["bea@example.org"], subject: "Hi", text: "Hello", '
            . 'attachments: ["mail/out/a.pdf"]}) { messageId userErrors { code } } }',
        ), [SendMail::class => $send]);

        self::assertEquals(new MailToSend(['bea@example.org'], 'Hi', 'Hello', ['mail/out/a.pdf']), $send->received());
        self::assertSame(
            ['data' => ['sendMail' => ['messageId' => 's1', 'userErrors' => []]]],
            Responses::json($answer),
        );
    }

    public function testMailRefusedNotFoundOrNotConnectedAreUserErrors(): void
    {
        $query = self::query(
            'mutation { sendMail(input: {to: ["x"], subject: "Hi", text: ""}) '
            . '{ messageId userErrors { path code message } } }',
        );

        self::assertSame(['data' => ['sendMail' => ['messageId' => null, 'userErrors' => [[
            'path' => ['input', 'subject'],
            'code' => 'INVALID',
            'message' => 'too long',
        ]]]]], self::sent($query, new InvalidMail('subject', 'too long')));
        self::assertSame(['data' => ['sendMail' => ['messageId' => null, 'userErrors' => [[
            'path' => ['input', 'attachments'],
            'code' => 'NOT_FOUND',
            'message' => 'No file at bills/a.pdf that mail may read (its own folder, mail/).',
        ]]]]], self::sent($query, new FileNotFound('bills/a.pdf')));
        self::assertSame(['data' => ['sendMail' => ['messageId' => null, 'userErrors' => [[
            'path' => null,
            'code' => 'NOT_GRANTED',
            'message' => 'mail has no Gmail connection: connect Gmail and grant it to mail on the Connections screen.',
        ]]]]], self::sent($query, new NotConnected('not_granted')));
    }

    public function testAnUpdateIsTheCommandAndAnswersTheLabels(): void
    {
        $update = StandIn::giving(new UpdatedMessage('m1', ['CATEGORY_UPDATES', 'Bills']));

        $answer = self::send(self::query(
            'mutation { updateMailMessage(input: {messageId: "m1", inbox: false, read: true, '
            . 'addLabels: ["Bills"], removeLabels: ["Old"]}) { messageId labels userErrors { code } } }',
        ), [UpdateMessage::class => $update]);

        self::assertEquals(new MessageUpdate('m1', false, true, ['Bills'], ['Old']), $update->received());
        self::assertSame(['data' => ['updateMailMessage' => [
            'messageId' => 'm1',
            'labels' => ['CATEGORY_UPDATES', 'Bills'],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testWhatAnUpdateLeavesOutStaysAsItIs(): void
    {
        $update = StandIn::giving(new UpdatedMessage('m1', []));

        self::send(self::query(
            'mutation { updateMailMessage(input: {messageId: "m1", read: false}) { messageId } }',
        ), [UpdateMessage::class => $update]);

        self::assertEquals(new MessageUpdate('m1', null, false, [], []), $update->received());
    }

    public function testAnUpdateRefusedOrNotFoundIsAUserError(): void
    {
        $query = self::query(
            'mutation { updateMailMessage(input: {messageId: "m1", addLabels: ["Bills"], removeLabels: ["Old"]}) '
            . '{ labels userErrors { path code message } } }',
        );

        self::assertSame(['data' => ['updateMailMessage' => ['labels' => null, 'userErrors' => [[
            'path' => ['input', 'addLabels'],
            'code' => 'INVALID',
            'message' => 'no',
        ]]]]], self::updated($query, new InvalidChange('addLabels', 'no')));
        self::assertSame(['data' => ['updateMailMessage' => ['labels' => null, 'userErrors' => [[
            'path' => null,
            'code' => 'INVALID',
            'message' => 'Nothing to change.',
        ]]]]], self::updated($query, new InvalidChange(null, 'Nothing to change.')));
        self::assertSame(['data' => ['updateMailMessage' => ['labels' => null, 'userErrors' => [[
            'path' => ['input', 'addLabels'],
            'code' => 'LABEL_NOT_FOUND',
            'message' => 'No label named "Bills" (mail never makes labels).',
        ]]]]], self::updated($query, new LabelNotFound('Bills')));
        self::assertSame(['data' => ['updateMailMessage' => ['labels' => null, 'userErrors' => [[
            'path' => ['input', 'removeLabels'],
            'code' => 'LABEL_NOT_FOUND',
            'message' => 'No label named "Old" (mail never makes labels).',
        ]]]]], self::updated($query, new LabelNotFound('Old')));
        self::assertSame(['data' => ['updateMailMessage' => ['labels' => null, 'userErrors' => [[
            'path' => ['input', 'messageId'],
            'code' => 'NOT_FOUND',
            'message' => 'No message with that id.',
        ]]]]], self::updated($query, new MessageNotFound('m1')));
        self::assertSame(['data' => ['updateMailMessage' => ['labels' => null, 'userErrors' => [[
            'path' => null,
            'code' => 'MISSING_SCOPE',
            'message' => 'The Gmail connection lacks a permission mail needs: connect it again with every scope.',
        ]]]]], self::updated($query, new NotConnected('missing_scope')));
    }

    public function testRenewingTheWatchAnswersTheStatusAndAProblem(): void
    {
        $watch = StandIn::giving(new NotConnected('failing'));

        $answer = self::send(
            self::query('mutation { renewMailWatch { status { gaps } userErrors { code } } }'),
            [
                WatchMailbox::class => $watch,
                ShowStatus::class => StandIn::giving(new MailStatus(new Mailbox(), [])),
            ],
        );

        self::assertEquals(new WatchRequest(false), $watch->received());
        self::assertSame(['data' => ['renewMailWatch' => [
            'status' => ['gaps' => 0],
            'userErrors' => [['code' => 'FAILING']],
        ]]], Responses::json($answer));
    }

    public function testRenewingTheWatchWithoutAProblemHasNoUserError(): void
    {
        $answer = self::send(
            self::query('mutation { renewMailWatch { userErrors { code } } }'),
            [
                WatchMailbox::class => StandIn::giving(new Watched(new DateTimeImmutable('2026-12-22T08:00:00Z'))),
                ShowStatus::class => StandIn::giving(new MailStatus(new Mailbox(), [])),
            ],
        );

        self::assertSame(['data' => ['renewMailWatch' => ['userErrors' => []]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = self::send(
            self::query('{ mailStatus { gaps } }'),
            [ShowStatus::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'ReadStatus'))],
        );

        self::assertSame(200, Responses::status($answer));
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testABodyThatIsNoGraphQLRequestIs400(): void
    {
        $answer = self::send(Requests::json('/graphql/admin', ['nothing' => 'here']), []);

        self::assertSame(400, Responses::status($answer));
    }

    public function testTheSubgraphGivesItsSchemaToTheGateway(): void
    {
        $json = Responses::json(self::send(self::query('{ _service { sdl } }'), []));

        self::assertIsArray($json);
        self::assertIsArray($json['data'] ?? null);
        self::assertIsArray($json['data']['_service'] ?? null);
        self::assertIsString($json['data']['_service']['sdl'] ?? null);
        self::assertStringContainsString('type MailStatus', $json['data']['_service']['sdl']);
    }

    /** The answer to a sendMail request, the use case giving what is given. */
    private static function updated(ServerRequestInterface $query, object $given): mixed
    {
        return Responses::json(self::send($query, [UpdateMessage::class => StandIn::giving($given)]));
    }

    private static function sent(ServerRequestInterface $query, object $given): mixed
    {
        return Responses::json(self::send($query, [SendMail::class => StandIn::giving($given)]));
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(ServerRequestInterface $request, array $standIns): mixed
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return $answer;
    }
}
