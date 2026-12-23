<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ChangeConversations\ChangeConversations;
use App\Application\ChangeConversations\Data\AskedChange;
use App\Application\ChangeConversations\Data\ConversationsToChange;
use App\Application\CountLabel\CountLabel;
use App\Application\CountLabel\Data\LabelQuery;
use App\Application\CreateLabel\CreateLabel;
use App\Application\CreateLabel\Data\LabelToCreate;
use App\Application\EstimateConversations\Data\EstimateQuery;
use App\Application\EstimateConversations\EstimateConversations;
use App\Application\GetConversation\Data\ConversationQuery;
use App\Application\GetConversation\GetConversation;
use App\Application\ListConversations\Data\ConversationsQuery;
use App\Application\ListConversations\ListConversations;
use App\Application\ListLabels\ListLabels;
use App\Application\UnsubscribeFromSender\Data\SenderToLeave;
use App\Application\UnsubscribeFromSender\UnsubscribeFromSender;
use App\Domain\Address;
use App\Domain\AttachmentInfo;
use App\Domain\ChangedConversations;
use App\Domain\Conversation;
use App\Domain\ConversationBatch;
use App\Domain\ConversationMessage;
use App\Domain\ConversationNotFound;
use App\Domain\FullConversation;
use App\Domain\InvalidChange;
use App\Domain\InvalidLabelName;
use App\Domain\Label;
use App\Domain\LabelCount;
use App\Domain\LabelExists;
use App\Domain\LabelNotFound;
use App\Domain\NoOneRequestWayOut;
use App\Domain\NotConnected;
use App\Domain\SenderAnswer;
use App\Domain\Unsubscribe;
use App\Domain\UnsubscribeWay;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** A port test: the subgraph's fields for sorting mail, stand-ins in place of their use cases. */
final class ConversationFieldsTest extends TestCase
{
    public function testABatchOfConversationsIsAnswered(): void
    {
        $list = StandIn::giving(new ConversationBatch([new Conversation(
            'c1',
            new Address('ada@example.org', 'Ada'),
            'Trip',
            new DateTimeImmutable('2026-12-15T08:00:00Z'),
            'Shall we?',
            2,
            true,
            ['INBOX'],
            new Unsubscribe(UnsubscribeWay::OneClick, 'https://a.example/u'),
        )], true));

        self::assertSame(['data' => ['mailConversations' => [
            'hasMore' => true,
            'nodes' => [[
                'conversationId' => 'c1',
                'from' => ['address' => 'ada@example.org', 'name' => 'Ada'],
                'subject' => 'Trip',
                'lastMessageAt' => '2026-12-15T08:00:00.000Z',
                'preview' => 'Shall we?',
                'messageCount' => 2,
                'hasAttachment' => true,
                'labelIds' => ['INBOX'],
                'unsubscribe' => ['way' => 'ONE_CLICK', 'address' => 'https://a.example/u'],
            ]],
        ]]], self::ask('{ mailConversations(search: "is:unread", labelIds: ["Label_7"], exclude: ["c0"], first: 5) {
            hasMore nodes { conversationId from { address name } subject lastMessageAt preview messageCount
            hasAttachment labelIds unsubscribe { way address } } } }', [ListConversations::class => $list]));
        self::assertEquals(new ConversationsQuery('is:unread', ['Label_7'], ['c0'], 5), $list->received());
    }

    public function testAConversationIsAnsweredInFull(): void
    {
        $get = StandIn::giving(new FullConversation('c1', 'Trip', [new ConversationMessage(
            'm1',
            null,
            [new Address('owner@example.org')],
            [new Address('bea@example.org')],
            new DateTimeImmutable('2026-12-15T08:00:00Z'),
            'Hi',
            '<p>Hi</p>',
            null,
            [new AttachmentInfo('plan.pdf', 'application/pdf', 5)],
        )]));

        self::assertSame(['data' => ['mailConversation' => [
            'conversationId' => 'c1',
            'subject' => 'Trip',
            'messages' => [[
                'messageId' => 'm1',
                'from' => null,
                'to' => [['address' => 'owner@example.org']],
                'cc' => [['address' => 'bea@example.org']],
                'sentAt' => '2026-12-15T08:00:00.000Z',
                'preview' => 'Hi',
                'html' => '<p>Hi</p>',
                'text' => null,
                'attachments' => [['name' => 'plan.pdf', 'size' => 5]],
            ]],
        ]]], self::ask('{ mailConversation(conversationId: "c1") { conversationId subject messages {
            messageId from { address } to { address } cc { address } sentAt preview html text
            attachments { name size } } } }', [GetConversation::class => $get]));
        self::assertEquals(new ConversationQuery('c1'), $get->received());
    }

    public function testTheLabelsAreAnswered(): void
    {
        self::assertSame(
            ['data' => ['mailLabels' => [['labelId' => 'Label_1', 'name' => 'Bills']]]],
            self::ask('{ mailLabels { labelId name } }', [
                ListLabels::class => StandIn::giving([new Label('Label_1', 'Bills')]),
            ]),
        );
    }

    public function testTheNumbersAreAnswered(): void
    {
        $count = StandIn::giving(new LabelCount(40, 3));
        $estimate = StandIn::giving(120);

        self::assertSame(
            ['data' => ['mailLabelCount' => ['conversations' => 40, 'unread' => 3], 'mailConversationEstimate' => 120]],
            self::ask('{ mailLabelCount(labelId: "INBOX") { conversations unread }
                mailConversationEstimate(search: "is:read", labelIds: ["Label_1"]) }', [
                CountLabel::class => $count,
                EstimateConversations::class => $estimate,
            ]),
        );
        self::assertEquals(new LabelQuery('INBOX'), $count->received());
        self::assertEquals(new EstimateQuery('is:read', ['Label_1']), $estimate->received());
    }

    public function testWhatIsNotThereIsNull(): void
    {
        self::assertSame(
            ['data' => ['mailConversation' => null, 'mailLabelCount' => null]],
            self::ask('{ mailConversation(conversationId: "c9") { subject }
                mailLabelCount(labelId: "x") { unread } }', [
                GetConversation::class => StandIn::giving(new ConversationNotFound('c9')),
                CountLabel::class => StandIn::giving(new LabelNotFound('x')),
            ]),
        );
    }

    #[DataProvider('problems')]
    public function testAProblemIsAGraphQLError(object $problem): void
    {
        $json = self::ask('{ mailConversations { hasMore } }', [ListConversations::class => StandIn::giving($problem)]);

        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    /** @return array<string, array{object}> */
    public static function problems(): array
    {
        return [
            'no connection' => [new NotConnected('not_granted')],
            'Gmail is down' => [new BrokenPipe(new RuntimeException('down'), 'FindConversations')],
        ];
    }

    public function testChangesAreMadeAndTheRefusedOnesNamed(): void
    {
        $change = StandIn::giving(new ChangedConversations(['c2']));

        self::assertSame(
            ['data' => ['changeMailConversations' => ['failedConversationIds' => ['c2'], 'userErrors' => []]]],
            self::ask('mutation { changeMailConversations(input: { changes: [
                { conversationId: "c1", removeLabelIds: ["INBOX"], trash: true },
                { conversationId: "c2", addLabelIds: ["STARRED"] }
            ] }) { failedConversationIds userErrors { code } } }', [ChangeConversations::class => $change]),
        );
        self::assertEquals(new ConversationsToChange([
            new AskedChange('c1', [], ['INBOX'], true),
            new AskedChange('c2', ['STARRED'], [], null),
        ]), $change->received());
    }

    #[DataProvider('refusals')]
    public function testAChangeThatWasNotMadeNamesThemAll(object $given, string $code): void
    {
        self::assertSame(
            ['data' => ['changeMailConversations' => [
                'failedConversationIds' => ['c1'],
                'userErrors' => [['code' => $code]],
            ]]],
            self::ask('mutation { changeMailConversations(input: { changes: [{ conversationId: "c1" }] })
                { failedConversationIds userErrors { code } } }', [
                ChangeConversations::class => StandIn::giving($given),
            ]),
        );
    }

    /** @return array<string, array{object, string}> */
    public static function refusals(): array
    {
        return [
            'nothing to change' => [new InvalidChange(null, 'Nothing to change.'), 'INVALID'],
            'no permission' => [new NotConnected('missing_scope'), 'MISSING_SCOPE'],
        ];
    }

    #[DataProvider('labels')]
    public function testALabelIsMadeOrRefused(object $given, mixed $expected): void
    {
        $create = StandIn::giving($given);

        self::assertSame(['data' => ['createMailLabel' => $expected]], self::ask(
            'mutation { createMailLabel(input: { name: "Later" }) { label { labelId name } userErrors { code } } }',
            [CreateLabel::class => $create],
        ));
        self::assertEquals(new LabelToCreate('Later'), $create->received());
    }

    /** @return array<string, array{object, mixed}> */
    public static function labels(): array
    {
        $failed = static fn (string $code): array => ['label' => null, 'userErrors' => [['code' => $code]]];

        return [
            'made' => [
                new Label('Label_9', 'Later'),
                ['label' => ['labelId' => 'Label_9', 'name' => 'Later'], 'userErrors' => []],
            ],
            'taken' => [new LabelExists('Later'), $failed('EXISTS')],
            'no name' => [new InvalidLabelName('A label needs a name.'), $failed('INVALID')],
            'no connection' => [new NotConnected('not_granted'), $failed('NOT_GRANTED')],
        ];
    }

    #[DataProvider('answers')]
    public function testTheSendersAnswerIsTold(object $given, ?string $answer, ?string $code): void
    {
        $unsubscribe = StandIn::giving($given);

        self::assertSame(['data' => ['unsubscribeMailConversation' => [
            'answer' => $answer,
            'userErrors' => $code === null ? [] : [['code' => $code]],
        ]]], self::ask(
            'mutation { unsubscribeMailConversation(input: { conversationId: "c1" }) { answer userErrors { code } } }',
            [UnsubscribeFromSender::class => $unsubscribe],
        ));
        self::assertEquals(new SenderToLeave('c1'), $unsubscribe->received());
    }

    /** @return array<string, array{object, string|null, string|null}> */
    public static function answers(): array
    {
        return [
            'accepted' => [SenderAnswer::Accepted, 'ACCEPTED', null],
            'not offered' => [new NoOneRequestWayOut('c1'), null, 'NOT_OFFERED'],
            'gone' => [new ConversationNotFound('c1'), null, 'NOT_FOUND'],
            'no connection' => [new NotConnected('not_granted'), null, 'NOT_GRANTED'],
        ];
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function ask(string $query, array $standIns): mixed
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint(Requests::json('/graphql/admin', ['query' => $query, 'variables' => []]));

        return $answer instanceof NotAccepted
            ? throw new LogicException('The endpoint did not take the request')
            : Responses::json($answer);
    }
}
