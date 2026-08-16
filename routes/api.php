<?php

use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ClaimController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\InsightController;
use App\Http\Controllers\Api\JobworkController;
use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Api\MappingController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PnlController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReturnController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Controllers\Api\WorkspaceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Zenvory API — a route-for-route port of the Express build's index.js
|--------------------------------------------------------------------------
|
| Every path, method and status code below is the one the React client already
| calls, so the front end needed no URL changes at all.
|
| The business-setup gate: everything under `$gated` is a module a seller can
| only open once the setup wizard is finished; until then those answer 403 with
| code "SETUP_REQUIRED" (RequireSetup middleware).
|
| /auth stays open — the client reads GET /auth/me to learn the state, and
| signing out must always work — as does /workspace, which the wizard reads and
| writes. The two workspace areas that ARE gated, team and plan management,
| carry setup.required on their own routes below.
|
| auth.required runs on the group so RequireSetup knows which workspace is
| asking; it short-circuits if the session is already resolved.
*/

Route::get('/health', fn () => response()->json([
    'ok' => true,
    'service' => 'zenvory-api',
    'time' => gmdate('Y-m-d\TH:i:s.v\Z'),
]));

Route::prefix('v1')->group(function () {

    /* ---------------- marketing (open, throttled) ----------------
       The public site's two forms: the /contact enquiry and the guides list.
       Unauthenticated by necessity — the person has no account yet — so these
       are the only writes in this API a stranger can reach, and the only ones
       carrying a rate limit. The limits are per IP and sized for a human at a
       keyboard: nobody sends five different enquiries in a minute, and nobody
       subscribes ten times. Both requests also carry a honeypot field that is
       rejected in validation, so a bot gets the same 422 a mistyped form does
       and learns nothing from the difference. */
    Route::prefix('leads')->group(function () {
        Route::post('/', [LeadController::class, 'store'])->middleware('throttle:5,1');
        Route::post('/subscribe', [LeadController::class, 'subscribe'])->middleware('throttle:10,1');
        Route::get('/unsubscribe', [LeadController::class, 'unsubscribe'])->middleware('throttle:30,1');
    });

    /* ---------------- auth (open) ---------------- */
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/accept-invite', [AuthController::class, 'acceptInvite']);
        Route::post('/forgot', [AuthController::class, 'forgot']);
        Route::post('/reset', [AuthController::class, 'reset']);

        Route::middleware('auth.required')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::patch('/me', [AuthController::class, 'updateMe']);
        });
    });

    /* ---------------- workspace (open during setup) ---------------- */
    Route::prefix('workspace')->middleware('auth.required')->group(function () {
        Route::get('/', [WorkspaceController::class, 'show']);
        Route::patch('/', [WorkspaceController::class, 'update'])->middleware('perm:manage_settings');

        // the setup wizard itself
        Route::patch('/setup/progress', [WorkspaceController::class, 'saveProgress'])->middleware('perm:manage_settings');
        Route::post('/setup', [WorkspaceController::class, 'finishSetup'])->middleware('perm:manage_settings');

        // plan + team are gated until setup is done
        Route::post('/plan', [WorkspaceController::class, 'changePlan'])->middleware(['setup.required', 'perm:manage_billing']);
        Route::get('/team', [WorkspaceController::class, 'team'])->middleware('setup.required');
        Route::post('/team/invite', [WorkspaceController::class, 'invite'])->middleware(['setup.required', 'perm:manage_team']);
        Route::patch('/team/{id}', [WorkspaceController::class, 'updateMember'])->middleware(['setup.required', 'perm:manage_team']);
        Route::delete('/team/{id}', [WorkspaceController::class, 'removeMember'])->middleware(['setup.required', 'perm:manage_team']);
    });

    /* ---------------- modules (behind the setup gate) ---------------- */
    Route::middleware(['auth.required', 'setup.required'])->group(function () {

        /* products — /export and /restock-suggestions are declared before
           /{id} so those literal paths are never captured as an id. */
        Route::prefix('products')->group(function () {
            Route::get('/', [ProductController::class, 'index']);
            Route::get('/export', [ProductController::class, 'export'])->middleware('perm:export_reports');
            Route::get('/restock-suggestions', [ProductController::class, 'restockSuggestions']);
            Route::post('/', [ProductController::class, 'store'])->middleware('perm:manage_products');
            Route::get('/{id}', [ProductController::class, 'show']);
            Route::patch('/{id}', [ProductController::class, 'update'])->middleware('perm:manage_products');
            Route::post('/{id}/adjust', [ProductController::class, 'adjust'])->middleware('perm:adjust_stock');
            Route::delete('/{id}', [ProductController::class, 'archive'])->middleware('perm:manage_products');
        });

        Route::prefix('uploads')->group(function () {
            Route::post('/', [UploadController::class, 'store'])->middleware('perm:import_data');
            Route::post('/{id}/commit', [UploadController::class, 'commit'])->middleware('perm:import_data');
            Route::get('/', [UploadController::class, 'index']);
            Route::get('/{id}', [UploadController::class, 'show']);
        });

        Route::prefix('orders')->group(function () {
            Route::get('/', [OrderController::class, 'index']);
            Route::get('/export', [OrderController::class, 'export'])->middleware('perm:export_reports');
            Route::get('/{id}', [OrderController::class, 'show']);
        });

        Route::prefix('returns')->group(function () {
            Route::get('/', [ReturnController::class, 'index']);
            Route::get('/patterns', [ReturnController::class, 'patterns']);
            Route::get('/export', [ReturnController::class, 'export'])->middleware('perm:export_reports');
            Route::post('/{id}/receive', [ReturnController::class, 'receive'])->middleware('perm:manage_returns');
            Route::post('/{id}/dispute', [ReturnController::class, 'dispute'])->middleware('perm:manage_returns');
            Route::post('/{id}/claim', [ReturnController::class, 'claim'])->middleware('perm:manage_claims');
        });

        Route::prefix('claims')->group(function () {
            Route::get('/', [ClaimController::class, 'index']);
            Route::get('/export', [ClaimController::class, 'export'])->middleware('perm:export_reports');
            Route::post('/', [ClaimController::class, 'store'])->middleware('perm:manage_claims');
            Route::patch('/{id}', [ClaimController::class, 'update'])->middleware('perm:manage_claims');
            Route::delete('/{id}', [ClaimController::class, 'destroy'])->middleware('perm:manage_claims');
        });

        Route::prefix('pnl')->group(function () {
            Route::get('/summary', [PnlController::class, 'summary']);
            // /by-sku/export before /by-sku so the longer path wins
            Route::get('/by-sku/export', [PnlController::class, 'exportBySku'])->middleware('perm:export_reports');
            Route::get('/by-sku', [PnlController::class, 'bySku']);
            Route::get('/by-day', [PnlController::class, 'byDay']);
            Route::get('/export', [PnlController::class, 'export'])->middleware('perm:export_reports');
        });

        Route::prefix('jobworks')->group(function () {
            Route::get('/', [JobworkController::class, 'index']);
            Route::get('/export', [JobworkController::class, 'export'])->middleware('perm:export_reports');
            Route::post('/', [JobworkController::class, 'store'])->middleware('perm:manage_jobworks');
            Route::post('/{id}/receive', [JobworkController::class, 'receive'])->middleware('perm:manage_jobworks');
            Route::patch('/{id}', [JobworkController::class, 'update'])->middleware('perm:manage_jobworks');
        });

        Route::prefix('alerts')->group(function () {
            Route::get('/', [AlertController::class, 'index']);
            Route::post('/read', [AlertController::class, 'markRead']);
            Route::post('/scan', [AlertController::class, 'scan']);
        });

        /* tasks — /export and /from-alert are literal, so they are declared
           before /{id} for the same reason products' /export is. */
        Route::prefix('tasks')->group(function () {
            Route::get('/', [TaskController::class, 'index']);
            Route::get('/export', [TaskController::class, 'export'])->middleware('perm:export_reports');
            Route::post('/', [TaskController::class, 'store'])->middleware('perm:manage_tasks');
            Route::post('/from-alert/{alertId}', [TaskController::class, 'fromAlert'])->middleware('perm:manage_tasks');
            Route::patch('/{id}', [TaskController::class, 'update'])->middleware('perm:manage_tasks');
            Route::delete('/{id}', [TaskController::class, 'destroy'])->middleware('perm:manage_tasks');
        });

        /* payments — settlements are read from the order book; payouts are the
           seller's own record of what the bank actually credited. Logging and
           reconciling a payout is import_data: it is bookkeeping, not settings. */
        Route::prefix('payments')->group(function () {
            Route::get('/settlements', [PaymentController::class, 'settlements']);
            Route::get('/settlements/export', [PaymentController::class, 'exportSettlements'])->middleware('perm:export_reports');
            Route::get('/payouts', [PaymentController::class, 'payouts']);
            Route::post('/payouts', [PaymentController::class, 'storePayout'])->middleware('perm:import_data');
            Route::post('/payouts/{id}/reconcile', [PaymentController::class, 'reconcile'])->middleware('perm:import_data');
            Route::delete('/payouts/{id}', [PaymentController::class, 'destroyPayout'])->middleware('perm:import_data');
        });

        Route::prefix('catalogs')->group(function () {
            Route::get('/', [CatalogController::class, 'index']);
            Route::get('/export', [CatalogController::class, 'export'])->middleware('perm:export_reports');
            Route::post('/', [CatalogController::class, 'store'])->middleware('perm:manage_catalogs');
            Route::get('/{id}', [CatalogController::class, 'show']);
            Route::patch('/{id}', [CatalogController::class, 'update'])->middleware('perm:manage_catalogs');
            Route::delete('/{id}', [CatalogController::class, 'destroy'])->middleware('perm:manage_catalogs');
            Route::post('/{id}/variants', [CatalogController::class, 'storeVariant'])->middleware('perm:manage_catalogs');
            Route::patch('/{id}/variants/{vid}', [CatalogController::class, 'updateVariant'])->middleware('perm:manage_catalogs');
            Route::delete('/{id}/variants/{vid}', [CatalogController::class, 'destroyVariant'])->middleware('perm:manage_catalogs');
        });

        /* mapping — /scan before /{id} so the literal path is never read as an id. */
        Route::prefix('mapping')->group(function () {
            Route::get('/', [MappingController::class, 'index']);
            Route::get('/export', [MappingController::class, 'export'])->middleware('perm:export_reports');
            Route::post('/scan', [MappingController::class, 'scan'])->middleware('perm:manage_mapping');
            Route::post('/{id}/accept', [MappingController::class, 'accept'])->middleware('perm:manage_mapping');
            Route::post('/{id}/ignore', [MappingController::class, 'ignore'])->middleware('perm:manage_mapping');
            Route::delete('/{id}', [MappingController::class, 'destroy'])->middleware('perm:manage_mapping');
        });

        Route::prefix('insights')->group(function () {
            Route::get('/', [InsightController::class, 'index']);
            Route::get('/export', [InsightController::class, 'export'])->middleware('perm:export_reports');
        });

        /* ai — every route needs use_ai, so the permission sits on the group. */
        Route::prefix('ai')->middleware('perm:use_ai')->group(function () {
            Route::get('/threads', [AiController::class, 'index']);
            Route::post('/threads', [AiController::class, 'store']);
            Route::get('/threads/{id}', [AiController::class, 'show']);
            Route::delete('/threads/{id}', [AiController::class, 'destroy']);
            Route::post('/ask', [AiController::class, 'ask']);
        });

        Route::get('/reports', [ReportController::class, 'index']);
        Route::get('/dashboard', [DashboardController::class, 'index']);
    });
});
