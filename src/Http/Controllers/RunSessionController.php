<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Reporting\SseReporter;
use HazemHammad\PostmanClone\Services\Running\CollectionRunner;
use HazemHammad\PostmanClone\Services\Running\Filters\RequestFilter;
use HazemHammad\PostmanClone\Services\Running\RunSessionDto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * v0.4.1 — `RunSession` HTTP surface.
 *
 *   - `POST   /api/run-sessions`             — create a pending session,
 *                                              return id + stream URL.
 *   - `GET    /api/run-sessions/{id}/stream` — open an SSE channel that
 *                                              drives CollectionRunner and
 *                                              flushes per-event frames.
 *   - `DELETE /api/run-sessions/{id}`        — mark the session aborted;
 *                                              the runner polls between
 *                                              requests and bails out.
 *   - `GET    /api/run-sessions/{id}`        — show endpoint (basic, for
 *                                              re-fetch after stream end;
 *                                              the full run report UI in
 *                                              task 3 extends this).
 */
class RunSessionController extends Controller
{
    public function __construct(private readonly CollectionRunner $runner) {}

    public function store(Request $request): JsonResponse
    {
        $data = Validator::make($request->all(), [
            'collection_id' => ['required', 'string'],
            'folder_id' => ['nullable', 'string'],
            'environment_id' => ['nullable', 'string'],
            'bail' => ['nullable', 'boolean'],
            'filter' => ['nullable', 'string'],
            'iterations' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ])->validate();

        // Probe the filter up front so the SPA modal can surface "tag:"
        // (and any future unsupported syntax) as a 422 instead of opening
        // an SSE stream that would silently drop the throw on the floor.
        if (! empty($data['filter'])) {
            try {
                (new RequestFilter($data['filter']))->matches(
                    new \HazemHammad\PostmanClone\Services\Collections\Dto\Request(
                        id: '_probe',
                        name: '_probe',
                        method: 'GET',
                        url: '',
                        headers: [],
                        params: [],
                        bodyMode: null,
                        body: null,
                        auth: null,
                    )
                );
            } catch (\RuntimeException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        }

        $session = RunSession::create([
            'collection_id' => $data['collection_id'],
            'folder_id' => $data['folder_id'] ?? null,
            'environment_id' => $data['environment_id'] ?? null,
            'status' => 'pending',
        ]);

        $prefix = config('postman-clone.route.prefix', 'postman');
        return response()->json([
            'id' => $session->id,
            'stream_url' => "/{$prefix}/api/run-sessions/{$session->id}/stream",
            'options' => [
                'bail' => (bool) ($data['bail'] ?? false),
                'filter' => $data['filter'] ?? null,
                'iterations' => (int) ($data['iterations'] ?? 1),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $session = RunSession::find($id);
        if ($session === null) {
            return response()->json(['message' => 'Not found'], 404);
        }

        // v0.4.2 — embed child Run records so the run-report SPA can
        // render summary card + timing histogram + per-request rows in a
        // single round trip. `outcomes` mirrors the saved evaluation
        // payload (`assertions_json`) so the report's per-row expander
        // reuses the v0.3 AssertionsPanel shape.
        $items = $session->runs()
            ->orderBy('id')
            ->get()
            ->map(function (\HazemHammad\PostmanClone\Models\Run $run): array {
                $ok = $this->runIsOk($run);
                return [
                    'run_id' => $run->id,
                    'request_id' => $run->request_id,
                    'request_name' => $run->request_name,
                    'method' => $run->method,
                    'url_raw' => $run->url_raw,
                    'url_resolved' => $run->url_resolved,
                    'response_status' => $run->response_status,
                    'response_headers' => $run->response_headers_json,
                    'response_body' => $run->response_body,
                    'response_body_truncated' => $run->response_body_truncated,
                    'request_payload' => $run->request_payload_json,
                    'timing_ms' => $run->timing_ms,
                    'error_kind' => $run->error_kind,
                    'error_message' => $run->error_message,
                    'ok' => $ok,
                    'outcomes' => $run->assertions_json ?? [],
                    'created_at' => $run->created_at?->toIso8601String(),
                ];
            })
            ->all();

        return response()->json(array_merge($session->toArray(), [
            'items' => $items,
        ]));
    }

    /**
     * A Run is "ok" if it succeeded transport-wise AND every saved
     * assertion outcome passed. Mirrors `CollectionRunner::isOk` so the
     * report UI groups pass/fail identically to the live runner.
     */
    private function runIsOk(\HazemHammad\PostmanClone\Models\Run $run): bool
    {
        if ($run->error_kind !== null) {
            return false;
        }
        $outcomes = $run->assertions_json ?? [];
        foreach ($outcomes as $outcome) {
            if (is_array($outcome) && array_key_exists('ok', $outcome) && $outcome['ok'] === false) {
                return false;
            }
        }
        return true;
    }

    public function destroy(int $id): JsonResponse
    {
        $session = RunSession::find($id);
        if ($session === null) {
            return response()->json(['message' => 'Not found'], 404);
        }
        // Only flip running/pending sessions — once terminal we don't
        // want a late DELETE to silently overwrite a passed/failed
        // result with `aborted`.
        if (in_array($session->status, ['pending', 'running'], true)) {
            $session->status = 'aborted';
            $session->ended_at = now();
            $session->save();
        }
        return response()->json(['status' => $session->status]);
    }

    public function stream(Request $request, int $id): StreamedResponse
    {
        $session = RunSession::find($id);
        if ($session === null) {
            abort(404);
        }

        $dto = new RunSessionDto(
            collectionId: $session->collection_id,
            folderId: $session->folder_id,
            environmentId: $session->environment_id,
            bail: $request->boolean('bail'),
            filter: $request->query('filter') ?: null,
            iterations: (int) ($request->query('iterations') ?? 1),
        );

        $runner = $this->runner;

        $response = new StreamedResponse(function () use ($session, $dto, $runner): void {
            // SSE essentials: no time limit, give the runner permission to
            // run for as long as it needs. Output buffering must be off so
            // each `flush()` reaches the client in real time.
            @set_time_limit(0);
            @ignore_user_abort(false);
            // In production we drop any host-installed output buffers so
            // every `flush()` reaches the wire; in the test harness
            // (`app.runningInConsole()`) the StreamedResponse uses its
            // own ob_start() to capture the body — popping that would
            // corrupt `streamedContent()`, so leave buffers alone there.
            if (! app()->runningInConsole()) {
                while (function_exists('ob_get_level') && ob_get_level() > 0) {
                    @ob_end_flush();
                }
            }

            $reporter = new SseReporter();
            $runner->run($session, $dto, $reporter);
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache');
        $response->headers->set('Connection', 'keep-alive');
        // Disable nginx/proxy buffering so the SSE byte stream isn't
        // collected up before being forwarded to the client.
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }
}
