<?php

use HazemHammad\PostmanClone\Http\Controllers\AppController;
use HazemHammad\PostmanClone\Http\Controllers\AssertionsController;
use HazemHammad\PostmanClone\Http\Controllers\AuthController;
use HazemHammad\PostmanClone\Http\Controllers\BootstrapController;
use HazemHammad\PostmanClone\Http\Controllers\ChainController;
use HazemHammad\PostmanClone\Http\Controllers\CollectionsController;
use HazemHammad\PostmanClone\Http\Controllers\CurlController;
use HazemHammad\PostmanClone\Http\Controllers\EnvironmentsController;
use HazemHammad\PostmanClone\Http\Controllers\FragmentController;
use HazemHammad\PostmanClone\Http\Controllers\HistoryController;
use HazemHammad\PostmanClone\Http\Controllers\IssuesController;
use HazemHammad\PostmanClone\Http\Controllers\MeController;
use HazemHammad\PostmanClone\Http\Controllers\RequestRunnerController;
use HazemHammad\PostmanClone\Http\Controllers\RunBodyController;
use HazemHammad\PostmanClone\Http\Controllers\RunBundleController;
use HazemHammad\PostmanClone\Http\Controllers\RunDiffController;
use HazemHammad\PostmanClone\Http\Controllers\RunPermalinkController;
use HazemHammad\PostmanClone\Http\Controllers\RunSessionController;
use HazemHammad\PostmanClone\Http\Controllers\SnippetController;
use HazemHammad\PostmanClone\Http\Controllers\ThemeController;
use Illuminate\Support\Facades\Route;

$prefix = config('postman-clone.route.prefix', 'postman');
// `web` is required so StartSession + cookie middleware fire — the GitHub
// OAuth flow stores a CSRF nonce in the session and reads it back after the
// redirect roundtrip, and the package's session-based "current user" lookup
// needs the same. Host-side middleware from access.middleware piles on top.
$middleware = array_merge(['web', 'postman-clone.gate'], config('postman-clone.access.middleware', []));

Route::group([
    'prefix' => $prefix,
    'middleware' => $middleware,
], function (): void {
    Route::get('/dist/{path}', function (string $path) {
        $file = __DIR__ . '/../resources/dist/' . $path;
        if (! is_file($file)) abort(404);
        $mime = match (pathinfo($file, PATHINFO_EXTENSION)) {
            'js' => 'application/javascript',
            'css' => 'text/css',
            'json' => 'application/json',
            'svg' => 'image/svg+xml',
            default => mime_content_type($file) ?: 'application/octet-stream',
        };
        return response()->file($file, ['Content-Type' => $mime, 'Cache-Control' => 'public, max-age=31536000, immutable']);
    })->where('path', '.*');

    Route::get('/', [AppController::class, 'show'])->name('postman-clone.app');

    Route::get('/auth/github/start', [AuthController::class, 'start']);
    Route::get('/auth/github/callback', [AuthController::class, 'callback']);

    Route::prefix('api')->group(function (): void {
        Route::get('/bootstrap', [BootstrapController::class, 'show']);

        Route::post('/auth/sign-out', [AuthController::class, 'signOut'])
            ->middleware('postman-clone.gh-auth');
        Route::get('/me', [MeController::class, 'show'])->middleware('postman-clone.gh-auth');

        Route::get('/collections', [CollectionsController::class, 'index']);
        // v0.7.9 — Lint endpoint must come BEFORE the `/{id}` show route:
        // `show` uses `.*` so it would swallow a path like `cfg:xxx/lint`
        // and feed `cfg:xxx/lint` to the registry as a single id.
        Route::get('/collections/{id}/lint', [CollectionsController::class, 'lint'])->where('id', '.*');
        Route::get('/collections/{id}', [CollectionsController::class, 'show'])->where('id', '.*');

        // v0.7.7 — editable design tokens (per-developer overrides).
        Route::get('/theme', [ThemeController::class, 'show']);
        Route::put('/theme', [ThemeController::class, 'update']);
        Route::delete('/theme', [ThemeController::class, 'destroy']);

        Route::get('/environments', [EnvironmentsController::class, 'index']);
        Route::put('/environments/{env}/variables/{name}', [EnvironmentsController::class, 'updateVariable']);
        Route::delete('/environments/{env}/variables/{name}', [EnvironmentsController::class, 'removeOverride']);

        Route::post('/runs', [RequestRunnerController::class, 'store']);
        Route::post('/preview', [RequestRunnerController::class, 'preview']);
        Route::post('/run/curl', [CurlController::class, 'render']);
        Route::post('/run/snippet', [SnippetController::class, 'render']);
        Route::post('/requests/postman-fragment', [FragmentController::class, 'store']);

        Route::post('/assertions/from-sample', [AssertionsController::class, 'fromSample']);
        Route::post('/assertions/evaluate', [AssertionsController::class, 'evaluate']);

        // v0.4.1 — collection/folder runner with live SSE progress.
        Route::post('/run-sessions', [RunSessionController::class, 'store']);
        Route::get('/run-sessions/{id}', [RunSessionController::class, 'show'])->whereNumber('id');
        Route::get('/run-sessions/{id}/stream', [RunSessionController::class, 'stream'])->whereNumber('id');
        Route::delete('/run-sessions/{id}', [RunSessionController::class, 'destroy'])->whereNumber('id');

        // v0.6.6 — chain runner endpoint. Synchronous for v0.6; SSE
        // mirrors the run-sessions shape and is a follow-up.
        // v0.6.2 — chain CRUD surface for the editor UI.
        Route::get('/chains', [ChainController::class, 'index']);
        Route::get('/chains/{id}', [ChainController::class, 'show'])->where('id', '[a-z0-9][a-z0-9_-]*');
        Route::put('/chains/{id}', [ChainController::class, 'update'])->where('id', '[a-z0-9][a-z0-9_-]*');
        Route::post('/chains/{id}/run', [ChainController::class, 'run'])->where('id', '[a-z0-9][a-z0-9_-]*');

        Route::get('/history', [HistoryController::class, 'index']);
        // v0.5.8 — must come before `/runs/{id}` so `diff` isn't parsed as
        // a run id when the `{id}` constraint is relaxed in tests.
        Route::get('/runs/diff', [RunDiffController::class, 'show']);
        Route::get('/runs/{id}', [HistoryController::class, 'show'])->whereNumber('id');
        Route::get('/runs/{id}/body', [RunBodyController::class, 'show'])->whereNumber('id');
        Route::get('/runs/{id}/detail', [RunPermalinkController::class, 'show'])->whereNumber('id');
        Route::post('/runs/{id}/bundle/export', [RunBundleController::class, 'export'])->whereNumber('id');
        Route::post('/bundles/import', [RunBundleController::class, 'import']);
        Route::delete('/runs/{id}', [HistoryController::class, 'destroy'])->whereNumber('id');

        Route::get('/issues', [IssuesController::class, 'index']);
        Route::get('/issues/counts', [IssuesController::class, 'counts']);
        Route::post('/issues', [IssuesController::class, 'store'])
            ->middleware('postman-clone.gh-auth');
        Route::post('/issues/sync-status', [IssuesController::class, 'syncStatus'])
            ->middleware('postman-clone.gh-auth');
        Route::get('/issues/suggest-assignee', [IssuesController::class, 'suggestAssignee'])
            ->middleware('postman-clone.gh-auth');
        Route::get('/issues/collaborators', [IssuesController::class, 'collaborators'])
            ->middleware('postman-clone.gh-auth');
        Route::get('/issues/{id}/thread', [IssuesController::class, 'thread'])
            ->middleware('postman-clone.gh-auth')->whereNumber('id');
        Route::post('/issues/{id}/refresh', [IssuesController::class, 'refresh'])
            ->middleware('postman-clone.gh-auth')->whereNumber('id');
    });

    // SPA catch-all — any deep link under /postman/ that isn't /api/* or
    // /dist/* falls through to the Blade shell so React Router can pick
    // it up client-side. Must be the last route in the group.
    Route::get('/{any}', [AppController::class, 'show'])
        ->where('any', '^(?!api|dist).*$')
        ->name('postman-clone.spa');
});
