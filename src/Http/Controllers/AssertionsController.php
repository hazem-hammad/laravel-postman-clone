<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Services\Assertions\AssertionDefinition;
use HazemHammad\PostmanClone\Services\Assertions\AssertionEvaluator;
use HazemHammad\PostmanClone\Services\Assertions\ExpectedSampleBuilder;
use HazemHammad\PostmanClone\Services\Execution\ResultDto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * HTTP surface for assertion-authoring helpers.
 *
 * Today this only exposes `fromSample` (v0.3.5): synthesise a JSON Schema +
 * default matchers from a captured response so the user can one-click append
 * them to the active tab. The SPA dialog calls this on open and on
 * strictness-change to refresh the preview before confirm.
 */
class AssertionsController extends Controller
{
    /**
     * POST /api/assertions/from-sample
     *
     * Body shape:
     *   - response_body   (string, required) — raw response body to infer from
     *   - response_status (int,    required) — emitted as `status equals N`
     *   - timing_ms       (int,    optional) — feeds the response_time bound
     *   - strictness      (string, optional) — strict | loose | required-only
     *                                          (defaults to strict)
     *
     * Returns the builder output verbatim — the SPA stringifies the schema
     * and appends it as a body.schema assertion plus the two default
     * matchers (status, response_time_ms).
     */
    public function fromSample(Request $request, ExpectedSampleBuilder $builder): JsonResponse
    {
        $validated = $request->validate([
            'response_body' => ['required', 'string'],
            'response_status' => ['required', 'integer'],
            'timing_ms' => ['nullable', 'integer'],
            'strictness' => ['nullable', 'in:strict,loose,required-only'],
        ]);

        return response()->json($builder->buildFromSample(
            sampleBody: $validated['response_body'],
            responseStatus: (int) $validated['response_status'],
            timingMs: (int) ($validated['timing_ms'] ?? 0),
            strictness: $validated['strictness'] ?? 'strict',
        ));
    }

    /**
     * POST /api/assertions/evaluate
     *
     * Server-side dry-run for the assertion evaluator: takes a captured
     * response snapshot plus an assertion list and returns the matching
     * `EvaluationResult` payload without touching history or running a
     * new request.
     *
     * The SPA fires this immediately after Save-as-expected so the new
     * rows produce real outcomes against the response that generated
     * them — the pass/fail strip turns green right away instead of
     * waiting for the next send (backlog v0.3.5 acceptance criterion 3).
     *
     * Body shape:
     *   - response_status   (int,    required) — captured response status
     *   - response_headers  (array,  optional) — { 'Name': ['v1', 'v2'] }
     *   - response_body     (string, optional) — raw body for body.* / extract
     *   - timing_ms         (int,    optional) — feeds response_time_ms
     *   - assertions        (array,  required) — list of assertion rows
     *
     * Returns `{ evaluation: { passed, outcomes, extracted } }`.
     */
    public function evaluate(Request $request, AssertionEvaluator $evaluator): JsonResponse
    {
        $validated = $request->validate([
            'response_status' => ['required', 'integer'],
            'response_headers' => ['nullable', 'array'],
            'response_body' => ['nullable', 'string'],
            'timing_ms' => ['nullable', 'integer'],
            'assertions' => ['required', 'array'],
            'assertions.*.matcher' => ['required_with:assertions', 'string'],
            'assertions.*.operator' => ['nullable', 'string'],
            'assertions.*.expected' => ['nullable'],
            'assertions.*.target_meta' => ['nullable', 'array'],
        ]);

        /** @var array<string, array<int, string>> $headers */
        $headers = is_array($validated['response_headers'] ?? null)
            ? $validated['response_headers']
            : [];
        $body = isset($validated['response_body']) && is_string($validated['response_body'])
            ? $validated['response_body']
            : '';

        $result = new ResultDto(
            status: (int) $validated['response_status'],
            headers: $headers,
            body: $body === '' ? null : $body,
            bodyTruncated: false,
            sizeBytes: $body === '' ? null : strlen($body),
            timingMs: (int) ($validated['timing_ms'] ?? 0),
            errorKind: null,
            errorMessage: null,
        );

        /** @var array<int, array<string, mixed>> $rows */
        $rows = $validated['assertions'];
        $defs = array_map(
            static fn (array $row): AssertionDefinition => AssertionDefinition::fromArray($row),
            $rows,
        );

        $eval = $evaluator->evaluate($result, $defs, $body);

        return response()->json(['evaluation' => $eval->toArray()]);
    }
}
