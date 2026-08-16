<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The team's to-do board.
 *
 * Every other module in Zenvory records something that already happened — an
 * order, a return, a payout. This one records what still has to. That makes two
 * things load-bearing:
 *
 *   * `done` is the only status that carries a timestamp. Reaching it stamps
 *     completed_at; leaving it takes the stamp back off, so a reopened task can
 *     never read as finished in a report or an export.
 *   * One alert raises at most one task (tasks.source_alert_id). Without that,
 *     the same low-stock warning spawns a fresh card on every click and the
 *     board fills with duplicates of a job already in hand — hence the 409.
 *
 * There is no state machine here on purpose: a to-do can go back to `todo` from
 * anywhere, which is the whole point of a board.
 */
class TaskController extends ApiController
{
    private const PRIORITIES = ['low', 'normal', 'high'];

    private const STATUSES = ['todo', 'doing', 'done', 'cancelled'];

    /**
     * "Late" has one definition and this is it: open work whose due date has
     * passed. The list, the tallies and the CSV all read it from here, so a card
     * can never be red on the board and missing from the overdue count.
     *
     * Today is bound as a parameter (Helpers::daysAgo(0)) rather than written as
     * CURDATE(): every date this app writes is UTC, and the MySQL session's idea
     * of today is not ours to assume.
     */
    private const OVERDUE = "(t.due_date IS NOT NULL AND t.due_date < ? AND t.status IN ('todo','doing'))";

    /** The one card shape — list, create and patch all answer with it. */
    private const SELECT = 't.*, u.name AS assignee_name, u.email AS assignee_email,
                CASE WHEN ' . self::OVERDUE . ' THEN 1 ELSE 0 END AS overdue';

    private const FROM = 'FROM tasks t LEFT JOIN users u ON u.id = t.assignee_id';

    /**
     * The WHERE every read shares.
     *
     * $scoped = false drops the assignee clause, which is how the pill tallies
     * can say what each scope WOULD return under the status and search filters
     * that are already on.
     */
    private function buildFilter(Request $request, bool $scoped = true): array
    {
        $q = Helpers::listParams($request)['q'];

        $where = 'WHERE t.workspace_id = ?';
        $args = [$this->wsId($request)];

        $status = $request->query('status');
        if ($status && in_array($status, self::STATUSES, true)) {
            $where .= ' AND t.status = ?';
            $args[] = $status;
        }

        if ($scoped) {
            $assignee = trim((string) $request->query('assignee', ''));

            if ($assignee === 'me') {
                $where .= ' AND t.assignee_id = ?';
                $args[] = $this->user($request)->id;
            } elseif ($assignee === 'unassigned') {
                $where .= ' AND t.assignee_id IS NULL';
            } elseif ($assignee !== '') {
                // A member id. Unknown ids simply match nothing — no 404 for a
                // filter, the same way the other lists treat an unknown status.
                $where .= ' AND t.assignee_id = ?';
                $args[] = $assignee;
            }
        }

        if ($q !== '') {
            $where .= ' AND (t.title LIKE ? OR t.notes LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%");
        }

        return [$where, $args];
    }

    /* GET /tasks */
    public function index(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset, 'sort' => $sort, 'dir' => $dir] =
            Helpers::listParams($request, 'created_at');

        [$where, $args] = $this->buildFilter($request);
        $sortCol = in_array($sort, ['created_at', 'due_date', 'priority', 'status', 'title'], true) ? $sort : 'created_at';

        /* Alphabetically, priority sorts high, low, normal — which is no order at
           all. Sorting by weight is what makes DESC mean "most urgent first". */
        $orderBy = $sortCol === 'priority'
            ? "FIELD(t.priority, 'low', 'normal', 'high') {$dir}, t.created_at DESC"
            : "t.{$sortCol} {$dir}";

        $today = Helpers::daysAgo(0);

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM tasks t {$where}", $args)->n;

        /* Column headers on the board read from here, so they stay right even
           when the page is only holding the first slice of a long backlog. */
        $statusCounts = [];
        foreach (DB::select("SELECT t.status, COUNT(*) AS n FROM tasks t {$where} GROUP BY t.status", $args) as $s) {
            $statusCounts[$s->status] = (int) $s->n;
        }

        [$unscoped, $unscopedArgs] = $this->buildFilter($request, false);
        $counts = DB::selectOne(
            'SELECT COALESCE(SUM(CASE WHEN t.assignee_id = ? THEN 1 ELSE 0 END), 0) AS mine,
                    COALESCE(SUM(CASE WHEN t.assignee_id IS NULL THEN 1 ELSE 0 END), 0) AS unassigned,
                    COALESCE(SUM(CASE WHEN ' . self::OVERDUE . ' THEN 1 ELSE 0 END), 0) AS overdue
             FROM tasks t ' . $unscoped,
            [$this->user($request)->id, $today, ...$unscopedArgs]
        );

        $rows = Num::rows(DB::select(
            'SELECT ' . self::SELECT . ' ' . self::FROM . " {$where} ORDER BY {$orderBy} LIMIT ? OFFSET ?",
            [$today, ...$args, $limit, $offset]
        ), 'tasks');

        return response()->json([
            'items' => TaskResource::collection($rows)->resolve(),
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'statusCounts' => (object) $statusCounts,
            'counts' => [
                'mine' => (int) $counts->mine,
                'unassigned' => (int) $counts->unassigned,
                'overdue' => (int) $counts->overdue,
            ],
        ]);
    }

    /* GET /tasks/export */
    public function export(Request $request)
    {
        [$where, $args] = $this->buildFilter($request);

        $rows = Num::rows(DB::select(
            'SELECT ' . self::SELECT . ' ' . self::FROM . " {$where} ORDER BY t.created_at DESC LIMIT 20000",
            [Helpers::daysAgo(0), ...$args]
        ), 'tasks');

        return Helpers::sendCSV('tasks.csv', Helpers::toCSV($rows, [
            ['key' => 'title', 'label' => 'Task'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'priority', 'label' => 'Priority'],
            ['key' => 'assignee_name', 'label' => 'Assignee'],
            ['key' => 'due_date', 'label' => 'Due'],
            ['label' => 'Overdue', 'get' => static fn ($t) => $t->overdue ? 'yes' : ''],
            ['key' => 'completed_at', 'label' => 'Completed'],
            ['key' => 'created_at', 'label' => 'Created'],
            ['key' => 'notes', 'label' => 'Notes'],
        ]));
    }

    /* POST /tasks */
    public function store(StoreTaskRequest $request)
    {
        $b = $request->validated();
        $status = $b['status'] ?? 'todo';
        $now = Helpers::now();
        $id = Helpers::uid('tsk');

        DB::insert(
            'INSERT INTO tasks (id, workspace_id, title, notes, assignee_id, created_by, priority, status,
                                due_date, completed_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $id, $this->wsId($request), $b['title'], $b['notes'] ?? null,
                $this->assigneeId($request, $b['assignee_id'] ?? null),
                $this->user($request)->id,
                $b['priority'] ?? 'normal', $status,
                $b['due_date'] ?? null,
                // Rare, but a task can be logged already finished.
                $status === 'done' ? $now : null,
                $now, $now,
            ]
        );

        return response()->json(['item' => $this->item($request, $id)], 201);
    }

    /* PATCH /tasks/:id — any field, status included */
    public function update(UpdateTaskRequest $request, string $id)
    {
        $t = $this->row($request, $id);
        $b = $request->validated();

        /* The COALESCE(?, col) update the older modules use cannot express
           "clear this", and a board has to: work gets unassigned, a due date
           gets dropped. So the SET list is built from the keys the request
           actually carried. The column names come from the fixed list below and
           never from the request, so nothing user-supplied reaches the SQL. */
        $sets = [];
        $args = [];

        foreach (['title', 'notes', 'priority', 'due_date'] as $col) {
            if (array_key_exists($col, $b)) {
                $sets[] = "{$col} = ?";
                $args[] = $b[$col];
            }
        }

        if (array_key_exists('assignee_id', $b)) {
            $sets[] = 'assignee_id = ?';
            $args[] = $this->assigneeId($request, $b['assignee_id']);
        }

        /* done is the only status that carries a timestamp, and leaving it takes
           the stamp back off — otherwise a reopened task keeps reading as
           finished everywhere completed_at is trusted. */
        if (array_key_exists('status', $b) && $b['status'] !== $t->status) {
            $sets[] = 'status = ?';
            $args[] = $b['status'];
            $sets[] = 'completed_at = ?';
            $args[] = $b['status'] === 'done' ? Helpers::now() : null;
        }

        $sets[] = 'updated_at = ?';
        $args[] = Helpers::now();

        DB::update('UPDATE tasks SET ' . implode(', ', $sets) . ' WHERE id = ?', [...$args, $t->id]);

        return response()->json(['item' => $this->item($request, $t->id)]);
    }

    /* DELETE /tasks/:id */
    public function destroy(Request $request, string $id)
    {
        $t = $this->row($request, $id);

        DB::delete('DELETE FROM tasks WHERE id = ?', [$t->id]);

        return response()->json(['ok' => true]);
    }

    /* POST /tasks/from-alert/:alertId — turn a warning into work someone owns */
    public function fromAlert(Request $request, string $alertId)
    {
        $alert = DB::selectOne(
            'SELECT * FROM alerts WHERE id = ? AND workspace_id = ?',
            [$alertId, $this->wsId($request)]
        );
        if (!$alert) {
            throw new ApiError(404, 'Alert not found');
        }

        $existing = DB::selectOne(
            'SELECT id FROM tasks WHERE workspace_id = ? AND source_alert_id = ?',
            [$this->wsId($request), $alert->id]
        );
        if ($existing) {
            throw new ApiError(409, 'A task already exists for this alert');
        }

        $b = $request->all();
        $now = Helpers::now();
        $id = Helpers::uid('tsk');

        // How loud the alert was is the best available guess at how urgent the
        // work is; the caller can override it.
        $bySeverity = ['critical' => 'high', 'warn' => 'normal', 'info' => 'low'];
        $priority = in_array($b['priority'] ?? null, self::PRIORITIES, true)
            ? $b['priority']
            : ($bySeverity[$alert->severity] ?? 'normal');

        DB::insert(
            "INSERT INTO tasks (id, workspace_id, title, notes, assignee_id, created_by, priority, status,
                                due_date, source_alert_id, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'todo', ?, ?, ?, ?)",
            [
                $id, $this->wsId($request), $alert->title, $alert->body,
                $this->assigneeId($request, $b['assignee_id'] ?? null),
                $this->user($request)->id, $priority,
                ($b['due_date'] ?? null) ?: null,
                $alert->id, $now, $now,
            ]
        );

        /* The warning has been acted on — it is a task now, so it stops sitting
           in the unread bell. `read` is a reserved word; it has to be quoted. */
        DB::update('UPDATE alerts SET `read` = 1 WHERE id = ?', [$alert->id]);

        return response()->json(['item' => $this->item($request, $id)], 201);
    }

    /* ---------------- helpers ---------------- */

    /** The raw row, scoped to the workspace. */
    private function row(Request $request, string $id)
    {
        $t = DB::selectOne('SELECT * FROM tasks WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$t) {
            throw new ApiError(404, 'Task not found');
        }

        return $t;
    }

    /** One card, in exactly the shape the list returns. */
    private function item(Request $request, string $id): array
    {
        $row = DB::selectOne(
            'SELECT ' . self::SELECT . ' ' . self::FROM . ' WHERE t.id = ? AND t.workspace_id = ?',
            [Helpers::daysAgo(0), $id, $this->wsId($request)]
        );

        return (new TaskResource(Num::row($row, 'tasks')))->resolve();
    }

    /**
     * A task can only be handed to somebody in this workspace. An id from
     * another team would put work on a board its owner can never open — and it
     * would leak that team's name onto this one's cards through the JOIN.
     */
    private function assigneeId(Request $request, $value): ?string
    {
        $id = is_string($value) ? trim($value) : '';
        if ($id === '') {
            return null;
        }

        $member = DB::selectOne(
            'SELECT id FROM users WHERE id = ? AND workspace_id = ?',
            [$id, $this->wsId($request)]
        );
        if (!$member) {
            throw new ApiError(422, 'Assign to someone on your team');
        }

        return $member->id;
    }
}
