<?php

declare(strict_types=1);

namespace App\Infrastructure\Google;

use App\Domain\Conversation;
use App\Domain\ConversationBatch;
use App\Domain\ConversationNotFound;
use App\Domain\Conversations;
use App\Domain\FullConversation;
use App\Domain\Label;
use App\Domain\LabelCount;
use App\Domain\LabelNotFound;
use App\Domain\NotConnected;
use Throwable;

use function Safe\preg_match;

/** The owner's conversations over Gmail's REST API (its threads). */
final readonly class HttpConversations implements Conversations
{
    /** conversations listed per page, and the most pages looked through for ones not excluded */
    private const int PAGE = 50;
    private const int PAGES = 10;
    /** what a Gmail id looks like */
    private const string ID = '/^[A-Za-z0-9_-]{1,64}$/';
    /** what a card needs of a conversation, and nothing else */
    private const string CARD = '?format=metadata&metadataHeaders=From&metadataHeaders=Subject'
        . '&metadataHeaders=List-Unsubscribe&metadataHeaders=List-Unsubscribe-Post'
        . '&fields=id,messages(id,labelIds,snippet,internalDate,payload(mimeType,headers))';

    public function __construct(private GmailApi $gmail)
    {
    }

    /**
     * It always starts from the first page: what the owner sorted since the last batch changed which
     * conversations match, so an old page's token would skip some.
     */
    public function search(string $search, array $labelIds, array $exclude, int $first): ConversationBatch|NotConnected
    {
        $ids = [];
        $page = '';
        $pages = 0;
        do {
            $answer = $this->gmail->call('GET', '/threads?' . self::query($search, $labelIds, self::PAGE, $page));
            if ($answer instanceof NotConnected) {
                return $answer;
            }
            $body = GmailApi::ok($answer, 'threads');
            foreach (Json::objects($body, 'threads') as $thread) {
                $id = Json::string($thread, 'id');
                if (!in_array($id, $exclude, true) && !in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
            $page = Json::string($body, 'nextPageToken');
        } while (count($ids) < $first && $page !== '' && ++$pages < self::PAGES);

        $answers = $this->gmail->read(array_map(
            static fn (string $id): string => '/threads/' . rawurlencode($id) . self::CARD,
            array_slice($ids, 0, $first),
        ));
        if ($answers instanceof NotConnected) {
            return $answers;
        }
        $conversations = [];
        foreach ($answers as $answer) {
            // deleted since it was listed, or not as documented: the others still come
            $conversation = $answer[0] === 404 ? null : self::card(GmailApi::ok($answer, 'thread'));
            if ($conversation !== null) {
                $conversations[] = $conversation;
            }
        }

        // nothing new ends the search, even with more pages: they hold only what was seen
        return new ConversationBatch(
            $conversations,
            $conversations !== [] && (count($ids) > $first || $page !== ''),
        );
    }

    public function estimate(string $search, array $labelIds): int|NotConnected
    {
        $answer = $this->gmail->call('GET', '/threads?' . self::query($search, $labelIds, 1));
        if ($answer instanceof NotConnected) {
            return $answer;
        }

        return self::number(GmailApi::ok($answer, 'threads'), 'resultSizeEstimate');
    }

    public function conversation(string $id): FullConversation|ConversationNotFound|NotConnected
    {
        if (preg_match(self::ID, $id) !== 1) {
            return new ConversationNotFound($id);
        }
        $answer = $this->gmail->call('GET', "/threads/$id?format=full");
        if ($answer instanceof NotConnected) {
            return $answer;
        }
        if ($answer[0] === 404 || $answer[0] === 400) {
            return new ConversationNotFound($id);
        }

        return GmailThread::full(GmailApi::ok($answer, 'thread'));
    }

    public function labels(): array|NotConnected
    {
        $answer = $this->gmail->call('GET', '/labels');
        if ($answer instanceof NotConnected) {
            return $answer;
        }
        $labels = [];
        foreach (Json::objects(GmailApi::ok($answer, 'labels'), 'labels') as $label) {
            if (Json::string($label, 'type') === 'user') {
                $labels[] = new Label(Json::string($label, 'id'), Json::string($label, 'name'));
            }
        }
        usort($labels, static fn (Label $a, Label $b): int => strnatcasecmp($a->name, $b->name));

        return $labels;
    }

    public function count(string $labelId): LabelCount|LabelNotFound|NotConnected
    {
        if (preg_match(self::ID, $labelId) !== 1) {
            return new LabelNotFound($labelId);
        }
        $answer = $this->gmail->call('GET', "/labels/$labelId");
        if ($answer instanceof NotConnected) {
            return $answer;
        }
        if ($answer[0] === 404 || $answer[0] === 400) {
            return new LabelNotFound($labelId);
        }
        $body = GmailApi::ok($answer, 'label');

        return new LabelCount(self::number($body, 'threadsTotal'), self::number($body, 'threadsUnread'));
    }

    /** @param array<array-key, mixed> $thread */
    private static function card(array $thread): ?Conversation
    {
        try {
            return GmailThread::card($thread);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * A search as the list's parameters. Written by hand: a label more is the same name once more.
     *
     * @param list<string> $labelIds
     */
    private static function query(string $search, array $labelIds, int $most, string $page = ''): string
    {
        $parts = ["maxResults=$most"];
        if ($search !== '') {
            $parts[] = 'q=' . rawurlencode($search);
        }
        foreach ($labelIds as $id) {
            $parts[] = 'labelIds=' . rawurlencode($id);
        }
        if ($page !== '') {
            $parts[] = 'pageToken=' . rawurlencode($page);
        }

        return implode('&', $parts);
    }

    /** @param array<array-key, mixed> $body */
    private static function number(array $body, string $key): int
    {
        return is_int($body[$key] ?? null) ? $body[$key] : 0;
    }
}
