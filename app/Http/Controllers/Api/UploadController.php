<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiError;
use App\Services\ImporterService;
use App\Support\Helpers;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The Import Center. Port of routes/uploads.js.
 *
 * multer's memoryStorage with a 15 MB cap becomes Laravel's UploadedFile, read
 * straight off the temp path — the file never needs to be persisted to disk,
 * because staging writes the normalised rows into uploads.staged_json and the
 * original is not kept.
 */
class UploadController extends ApiController
{
    private const KINDS = ['orders', 'payments', 'returns'];

    /** 15 MB, as multer's limits.fileSize. */
    private const MAX_BYTES = 15 * 1024 * 1024;

    /* POST /uploads — parse + stage a report file */
    public function store(Request $request)
    {
        $kind = $request->input('kind');
        if (!$kind || !in_array($kind, self::KINDS, true)) {
            throw new ApiError(422, 'kind must be orders, payments, or returns');
        }

        $file = $request->file('file');
        if (!$file || !$file->isValid()) {
            throw new ApiError(422, 'Attach a CSV or Excel file');
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw new ApiError(413, 'That file is larger than the 15 MB limit');
        }

        $ws = $this->workspace($request);

        $result = ImporterService::stage(
            $ws,
            $this->user($request),
            $kind,
            $file->getClientOriginalName(),
            file_get_contents($file->getRealPath())
        );

        return response()->json($result, 201);
    }

    /* POST /uploads/:id/commit — import staged rows */
    public function commit(Request $request, string $id)
    {
        $ws = $this->workspace($request);

        return response()->json(ImporterService::commit($ws, $this->user($request), $id));
    }

    /* GET /uploads — history */
    public function index(Request $request)
    {
        ['page' => $page, 'limit' => $limit, 'offset' => $offset] = Helpers::listParams($request);

        $where = 'WHERE u.workspace_id = ?';
        $args = [$this->wsId($request)];

        $kind = $request->query('kind');
        if ($kind && in_array($kind, self::KINDS, true)) {
            $where .= ' AND u.kind = ?';
            $args[] = $kind;
        }

        $total = (int) DB::selectOne("SELECT COUNT(*) AS n FROM uploads u {$where}", $args)->n;

        $rows = Num::rows(DB::select(
            "SELECT u.id, u.kind, u.filename, u.status, u.rows_total, u.rows_imported, u.rows_updated, u.rows_failed,
                    u.created_at, u.committed_at, us.name AS uploaded_by_name
             FROM uploads u LEFT JOIN users us ON us.id = u.uploaded_by
             {$where} ORDER BY u.created_at DESC LIMIT ? OFFSET ?",
            [...$args, $limit, $offset]
        ), 'uploads');

        return response()->json([
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
        ]);
    }

    /* GET /uploads/:id — detail incl. row errors */
    public function show(Request $request, string $id)
    {
        $up = DB::selectOne('SELECT * FROM uploads WHERE id = ? AND workspace_id = ?', [$id, $this->wsId($request)]);
        if (!$up) {
            throw new ApiError(404, 'Upload not found');
        }

        return response()->json([
            'item' => [
                'id' => $up->id,
                'kind' => $up->kind,
                'filename' => $up->filename,
                'status' => $up->status,
                'rows_total' => (int) $up->rows_total,
                'rows_imported' => (int) $up->rows_imported,
                'rows_updated' => (int) $up->rows_updated,
                'rows_failed' => (int) $up->rows_failed,
                'created_at' => $up->created_at,
                'committed_at' => $up->committed_at,
                'mapping' => (object) (json_decode($up->mapping_json ?: '{}', true) ?: []),
                'errors' => json_decode($up->errors_json ?: '[]', true) ?: [],
            ],
        ]);
    }
}
