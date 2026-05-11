<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Collections\CollectionRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * v0.5.2 — read-only permalink endpoint for a stored Run.
 *
 * Returns the full Run record plus enough surrounding context to render a
 * standalone report view: the parent RunSession (when the run was part of a
 * collection runner invocation) and the parent collection's display name
 * (resolved through `CollectionRegistry`, since collections aren't models).
 *
 * Access is gated by the same `postman-clone.gate` stack that protects every
 * other endpoint in the package — there is no public/unauthenticated path.
 */
class RunPermalinkController extends Controller
{
    public function __construct(
        private readonly CollectionRegistry $collections = new CollectionRegistry(),
    ) {}

    public function show(int $id): JsonResponse
    {
        $run = Run::find($id);
        if ($run === null) {
            abort(404);
        }

        $session = $run->run_session_id
            ? RunSession::find($run->run_session_id)
            : null;

        $collectionName = null;
        if ($run->collection_id !== null) {
            $entry = $this->collections->find($run->collection_id);
            $collectionName = $entry['name'] ?? null;
        }

        return response()->json([
            'run' => $this->fullRun($run),
            'session' => $session ? $this->sessionSummary($session) : null,
            'collection_name' => $collectionName,
            'request_name' => $run->request_name,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function fullRun(Run $r): array
    {
        return [
            'id' => $r->id,
            'method' => $r->method,
            'url_raw' => $r->url_raw,
            'url_resolved' => $r->url_resolved,
            'response_status' => $r->response_status,
            'error_kind' => $r->error_kind,
            'error_message' => $r->error_message,
            'timing_ms' => $r->timing_ms,
            'request_name' => $r->request_name,
            'collection_id' => $r->collection_id,
            'request_id' => $r->request_id,
            'environment_id' => $r->environment_id,
            'request_payload_json' => $r->request_payload_json,
            'response_headers_json' => $r->response_headers_json,
            'response_body' => $r->response_body,
            'response_body_truncated' => $r->response_body_truncated,
            'response_size_bytes' => $r->response_size_bytes,
            'assertions_json' => $r->assertions_json,
            'extracted_json' => $r->extracted_json,
            'created_at' => optional($r->created_at)->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function sessionSummary(RunSession $s): array
    {
        return [
            'id' => $s->id,
            'collection_id' => $s->collection_id,
            'folder_id' => $s->folder_id,
            'environment_id' => $s->environment_id,
            'status' => $s->status,
            'total' => $s->total,
            'passed' => $s->passed,
            'failed' => $s->failed,
            'skipped' => $s->skipped,
            'started_at' => optional($s->started_at)->toIso8601String(),
            'ended_at' => optional($s->ended_at)->toIso8601String(),
        ];
    }
}
