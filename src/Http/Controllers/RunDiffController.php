<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Sharing\RunDiffer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * v0.5.8 — diff endpoint comparing two stored Run records.
 *
 * `GET /api/runs/diff?a=<id>&b=<id>` loads both runs and returns four
 * payload blocks: the run summaries (so the SPA doesn't need a second
 * round-trip), a status before/after pair, a flat header change list, and
 * the structural JSON body diff. When either body fails to JSON-decode the
 * `body_diff` field is `null` — the SPA falls back to side-by-side raw text.
 *
 * Header diffs use a simple key-union compare with case-insensitive
 * matching (HTTP headers are canonically case-insensitive). The list-vs-list
 * value semantics mirror Laravel's `response_headers_json` shape, where each
 * value is an array even for single-value headers.
 */
class RunDiffController extends Controller
{
    public function __construct(
        private readonly RunDiffer $differ = new RunDiffer(),
    ) {}

    public function show(Request $request): JsonResponse
    {
        $aId = $request->query('a');
        $bId = $request->query('b');
        if (! is_numeric($aId) || ! is_numeric($bId)) {
            return response()->json([
                'message' => 'Both `a` and `b` query parameters are required and must be numeric.',
            ], 422);
        }

        $left = Run::find((int) $aId);
        $right = Run::find((int) $bId);

        if ($left === null || $right === null) {
            abort(404);
        }

        return response()->json([
            'left' => $this->runSummary($left),
            'right' => $this->runSummary($right),
            'status_diff' => [
                'left' => $left->response_status,
                'right' => $right->response_status,
            ],
            'header_diff' => $this->headerDiff(
                $left->response_headers_json ?? [],
                $right->response_headers_json ?? [],
            ),
            'body_diff' => $this->bodyDiff($left->response_body, $right->response_body),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function runSummary(Run $r): array
    {
        return [
            'run_id' => $r->id,
            'method' => $r->method,
            'url_resolved' => $r->url_resolved,
            'status' => $r->response_status,
            'timing_ms' => $r->timing_ms,
            'request_id' => $r->request_id,
            'request_name' => $r->request_name,
            'headers' => $r->response_headers_json ?? [],
            'body' => $r->response_body,
            'created_at' => optional($r->created_at)->toIso8601String(),
        ];
    }

    /**
     * Flatten a header diff into a list of change entries the SPA can
     * render as a single table.
     *
     * @param array<string, array<int, string>|string> $a
     * @param array<string, array<int, string>|string> $b
     * @return array<int, array{key: string, kind: 'added'|'removed'|'changed', left?: string, right?: string}>
     */
    private function headerDiff(array $a, array $b): array
    {
        $aNorm = $this->normalizeHeaders($a);
        $bNorm = $this->normalizeHeaders($b);
        $keys = array_unique(array_merge(array_keys($aNorm), array_keys($bNorm)));
        sort($keys);

        $out = [];
        foreach ($keys as $key) {
            $hasLeft = array_key_exists($key, $aNorm);
            $hasRight = array_key_exists($key, $bNorm);
            if ($hasLeft && ! $hasRight) {
                $out[] = ['key' => $key, 'kind' => 'removed', 'left' => $aNorm[$key]];
            } elseif (! $hasLeft && $hasRight) {
                $out[] = ['key' => $key, 'kind' => 'added', 'right' => $bNorm[$key]];
            } elseif ($aNorm[$key] !== $bNorm[$key]) {
                $out[] = [
                    'key' => $key,
                    'kind' => 'changed',
                    'left' => $aNorm[$key],
                    'right' => $bNorm[$key],
                ];
            }
        }
        return $out;
    }

    /**
     * Normalize header maps to `lowercased-name => "v1, v2"` so the diff
     * is case-insensitive and array-of-values vs scalar don't trip it up.
     *
     * @param array<string, array<int, string>|string> $headers
     * @return array<string, string>
     */
    private function normalizeHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $name => $value) {
            $key = strtolower((string) $name);
            $out[$key] = is_array($value) ? implode(', ', $value) : (string) $value;
        }
        return $out;
    }

    /**
     * Decode both response bodies as JSON and emit a structural diff.
     * Returns `null` when either side is not valid JSON — the SPA renders
     * the raw bodies side-by-side in that case.
     *
     * @return array<int, array{path: string, kind: string, left?: mixed, right?: mixed}>|null
     */
    private function bodyDiff(?string $left, ?string $right): ?array
    {
        if ($left === null || $right === null) {
            return null;
        }
        $a = json_decode($left, true);
        if (json_last_error() !== JSON_ERROR_NONE) return null;
        $b = json_decode($right, true);
        if (json_last_error() !== JSON_ERROR_NONE) return null;
        return $this->differ->diff($a, $b);
    }
}
