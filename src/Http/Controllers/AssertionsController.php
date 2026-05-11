<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Services\Assertions\ExpectedSampleBuilder;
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
}
