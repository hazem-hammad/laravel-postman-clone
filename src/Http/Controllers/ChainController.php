<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Chains\ChainRegistry;
use HazemHammad\PostmanClone\Services\Chains\ChainRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use InvalidArgumentException;

/**
 * v0.6.6 — HTTP surface for chains.
 *
 *   - `POST /api/chains/{id}/run` — run a registered chain end-to-end
 *     and return the completed `RunSession` JSON. Synchronous for v0.6;
 *     SSE streaming follows the same shape as `/api/run-sessions/*` and
 *     can be added in a v0.6 follow-up without breaking this contract.
 *
 * The chain `id` is the slug declared inside the chain file (validated
 * by the JSON Schema), not a numeric key. `ChainRegistry` maps id →
 * path; unknown ids return 404 so a misconfigured CI hook gets a clear
 * error instead of a silent no-op.
 */
class ChainController extends Controller
{
    public function __construct(
        private readonly ChainRegistry $registry,
        private readonly ChainRunner $runner,
    ) {}

    public function run(Request $request, string $id): JsonResponse
    {
        try {
            $chain = $this->registry->load($id);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }

        $envOverride = $request->input('environment_id');
        $envId = is_string($envOverride) && $envOverride !== '' ? $envOverride : null;

        $session = RunSession::create([
            'collection_id' => 'chain:' . $chain->id,
            'environment_id' => $envId,
            'status' => 'pending',
        ]);

        $this->runner->run($chain, $session, reporter: null, environmentId: $envId);

        $session->refresh();

        return response()->json([
            'id' => $session->id,
            'chain_id' => $chain->id,
            'chain_name' => $chain->name,
            'status' => $session->status,
            'total' => $session->total,
            'passed' => $session->passed,
            'failed' => $session->failed,
            'skipped' => $session->skipped,
            'started_at' => optional($session->started_at)->toIso8601String(),
            'ended_at' => optional($session->ended_at)->toIso8601String(),
            'summary_json' => $session->summary_json,
        ]);
    }
}
