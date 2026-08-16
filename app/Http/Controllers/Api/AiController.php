<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Http\Requests\AskAiRequest;
use App\Http\Resources\AiMessageResource;
use App\Http\Resources\AiThreadResource;
use App\Services\AiGroundingService;
use App\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The AI manager: grounded Q&A over the seller's own numbers.
 *
 * Every answer is produced from a snapshot built here and stored alongside it,
 * so "What it sees" can always show the exact figures behind a reply. Whether
 * the wording came from Claude or the built-in analyst, the numbers are the
 * same ones — see App\Services\AiGroundingService.
 */
class AiController extends ApiController
{
    /** Threads are titled from the seller's first question; the column is VARCHAR(512). */
    private const TITLE_MAX = 120;

    /** Prior turns handed to the answerer as conversation context. */
    private const HISTORY_LIMIT = 10;

    /* GET /ai/threads — newest first */
    public function index(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset, 'sort' => $sort, 'dir' => $dir, 'q' => $q] =
            Helpers::listParams($request, 'updated_at');

        $where = 'WHERE t.workspace_id = ?';
        $args = [$this->wsId($request)];

        if ($q !== '') {
            $where .= ' AND t.title LIKE ?';
            $args[] = "%{$q}%";
        }

        $sortCol = in_array($sort, ['updated_at', 'created_at', 'title'], true) ? $sort : 'updated_at';

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM ai_threads t {$where}", $args)->n;

        $rows = DB::select(
            "SELECT t.*,
                    (SELECT COUNT(*) FROM ai_messages m
                      WHERE m.thread_id = t.id AND m.workspace_id = t.workspace_id) AS message_count
             FROM ai_threads t {$where} ORDER BY t.{$sortCol} {$dir} LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        );

        return response()->json([
            'items' => AiThreadResource::collection($rows)->resolve(),
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
        ]);
    }

    /* POST /ai/threads — start an empty conversation */
    public function store(Request $request)
    {
        $seed = $request->input('question') ?? $request->input('title');
        $id = Helpers::uid('thr');
        $now = Helpers::now();

        DB::insert(
            'INSERT INTO ai_threads (id, workspace_id, title, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $this->wsId($request), self::titleFrom($seed), $this->user($request)->id, $now, $now]
        );

        return response()->json([
            'thread' => (new AiThreadResource($this->findThread($request, $id)))->resolve(),
        ], 201);
    }

    /* GET /ai/threads/:id — the thread with its full transcript */
    public function show(Request $request, string $id)
    {
        $thread = $this->findThread($request, $id);

        return response()->json([
            'thread' => (new AiThreadResource($thread))->resolve(),
            'messages' => AiMessageResource::collection(
                $this->messagesOf($this->wsId($request), $thread->id)
            )->resolve(),
        ]);
    }

    /* DELETE /ai/threads/:id */
    public function destroy(Request $request, string $id)
    {
        $thread = $this->findThread($request, $id);
        $wsId = $this->wsId($request);

        // fk_messages_thread cascades, but deleting both explicitly in one
        // transaction keeps the behaviour identical on any connection whose
        // foreign keys are not enforced.
        DB::transaction(function () use ($wsId, $thread) {
            DB::delete('DELETE FROM ai_messages WHERE thread_id = ? AND workspace_id = ?', [$thread->id, $wsId]);
            DB::delete('DELETE FROM ai_threads WHERE id = ? AND workspace_id = ?', [$thread->id, $wsId]);
        });

        return response()->json(['ok' => true]);
    }

    /* POST /ai/ask — the whole feature in one call */
    public function ask(AskAiRequest $request)
    {
        $wsId = $this->wsId($request);
        $question = $request->input('question');
        $threadId = $request->input('thread_id');

        $thread = ($threadId !== null && $threadId !== '')
            ? $this->findThread($request, $threadId)
            : null;

        // Earlier turns are read before the new question is stored, so the
        // answerer receives context and the question separately.
        $history = $thread ? $this->historyOf($wsId, $thread->id) : [];

        if (!$thread) {
            $newId = Helpers::uid('thr');
            $now = Helpers::now();
            DB::insert(
                'INSERT INTO ai_threads (id, workspace_id, title, created_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$newId, $wsId, self::titleFrom($question), $this->user($request)->id, $now, $now]
            );
            $thread = $this->findThread($request, $newId);
        }

        $this->insertMessage($wsId, $thread->id, 'user', $question, null);

        $snapshot = AiGroundingService::snapshot($wsId);
        $answer = AiGroundingService::answer($question, $snapshot, $history);

        $assistantId = $this->insertMessage(
            $wsId,
            $thread->id,
            'assistant',
            $answer['text'],
            // JSON_INVALID_UTF8_SUBSTITUTE: a SKU name imported from a seller CSV
            // is not guaranteed to be valid UTF-8, and without it one bad byte
            // makes json_encode return false — storing no snapshot at all, which
            // is exactly the audit trail this column exists to keep.
            json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
        );

        // The sidebar sorts on updated_at, so an answered thread floats to the top.
        DB::update(
            'UPDATE ai_threads SET updated_at = ? WHERE id = ? AND workspace_id = ?',
            [Helpers::now(), $thread->id, $wsId]
        );

        $message = DB::selectOne(
            'SELECT * FROM ai_messages WHERE id = ? AND workspace_id = ?',
            [$assistantId, $wsId]
        );

        return response()->json([
            'thread' => (new AiThreadResource($this->findThread($request, $thread->id)))->resolve(),
            'message' => (new AiMessageResource($message))->resolve(),
            'source' => $answer['source'],
        ], 201);
    }

    /* ---------------------------------------------------------------- */

    private function findThread(Request $request, string $id)
    {
        $thread = DB::selectOne(
            'SELECT * FROM ai_threads WHERE id = ? AND workspace_id = ?',
            [$id, $this->wsId($request)]
        );

        if (!$thread) {
            throw new ApiError(404, 'Conversation not found');
        }

        return $thread;
    }

    /**
     * The transcript, oldest first.
     *
     * insertMessage() keeps created_at strictly increasing within a thread, so
     * this ordering is total. The two tiebreaks only ever matter if a row got
     * in some other way: user before assistant is the right guess for a pair
     * that somehow shares a second, and the id keeps the result stable.
     */
    private function messagesOf(string $wsId, string $threadId): array
    {
        return DB::select(
            "SELECT * FROM ai_messages WHERE thread_id = ? AND workspace_id = ?
             ORDER BY created_at ASC, CASE WHEN role = 'user' THEN 0 ELSE 1 END ASC, id ASC",
            [$threadId, $wsId]
        );
    }

    /** The last few turns as { role, content } pairs, oldest first. */
    private function historyOf(string $wsId, string $threadId): array
    {
        $rows = $this->messagesOf($wsId, $threadId);
        $rows = array_slice($rows, -(self::HISTORY_LIMIT * 2));

        return array_map(static fn ($m) => [
            'role' => $m->role,
            'content' => (string) $m->content,
        ], $rows);
    }

    /**
     * Append a turn, stamped so the transcript can never sort out of order.
     *
     * created_at is a DATETIME — one-second resolution — and it is the only
     * column the transcript can be ordered by. The analyst answers instantly,
     * so a question and its answer land in the same second, and two suggested
     * questions fired in quick succession land in the same second as each
     * other. Each turn is therefore stamped at least a second after the last
     * one in its thread, which makes created_at strictly increasing per thread.
     */
    private function insertMessage(string $wsId, string $threadId, string $role, string $content, ?string $snapshot): string
    {
        $id = Helpers::uid('msg');
        $at = Helpers::now();

        $last = DB::selectOne(
            'SELECT MAX(created_at) AS t FROM ai_messages WHERE thread_id = ? AND workspace_id = ?',
            [$threadId, $wsId]
        );
        if (!empty($last->t) && $last->t >= $at) {
            $at = gmdate('Y-m-d H:i:s', strtotime($last->t . ' UTC') + 1);
        }

        DB::insert(
            'INSERT INTO ai_messages (id, workspace_id, thread_id, role, content, snapshot, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $wsId, $threadId, $role, $content, $snapshot, $at]
        );

        return $id;
    }

    /** The first question, trimmed to something that fits a sidebar row. */
    private static function titleFrom($seed): string
    {
        $text = trim((string) ($seed ?? ''));
        // Newlines would break the one-line row, and collapsing runs of spaces
        // keeps a pasted question from looking ragged.
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($text === '') {
            return 'New conversation';
        }

        return mb_strlen($text) > self::TITLE_MAX
            ? rtrim(mb_substr($text, 0, self::TITLE_MAX - 1)) . '…'
            : $text;
    }
}
