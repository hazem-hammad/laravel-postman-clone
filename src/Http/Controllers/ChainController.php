<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Chains\ChainLoader;
use HazemHammad\PostmanClone\Services\Chains\ChainRegistry;
use HazemHammad\PostmanClone\Services\Chains\ChainRunner;
use HazemHammad\PostmanClone\Services\Chains\ChainSchemaValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use InvalidArgumentException;
use Throwable;

/**
 * v0.6.6 — HTTP surface for chains.
 *
 *   - `GET  /api/chains`          — list registered chains (v0.6.2).
 *   - `GET  /api/chains/{id}`     — full chain document (v0.6.2).
 *   - `PUT  /api/chains/{id}`     — replace chain document on disk (v0.6.2).
 *   - `POST /api/chains/{id}/run` — run a chain end-to-end (v0.6.6).
 *
 * The chain `id` is the slug declared inside the chain file (validated by
 * the JSON Schema), not a numeric key. `ChainRegistry` maps id → path;
 * unknown ids return 404 so a misconfigured CI hook gets a clear error
 * instead of a silent no-op.
 *
 * Persisting a chain (PUT) writes back as canonical JSON. YAML round-trip
 * is intentionally not supported in v0.6 — if the source file is YAML the
 * controller writes the new content alongside it as a `.json` sibling and
 * returns a warning so the editing flow stays predictable.
 */
class ChainController extends Controller
{
    public function __construct(
        private readonly ChainRegistry $registry,
        private readonly ChainRunner $runner,
    ) {}

    /**
     * GET /api/chains
     */
    public function index(): JsonResponse
    {
        $rows = [];
        foreach ($this->registry->all() as $entry) {
            $stepCount = 0;
            try {
                $chain = ChainLoader::loadFromFile($entry['path']);
                $stepCount = count($chain->steps);
            } catch (Throwable) {
                // Surface as 0 — the row still lists so users can see the
                // bad chain and click into it. Detail endpoint will report
                // the schema error on its own.
            }
            $rows[] = [
                'id' => $entry['id'],
                'name' => $entry['name'],
                'step_count' => $stepCount,
            ];
        }

        return response()->json(['data' => $rows]);
    }

    /**
     * GET /api/chains/{id}
     */
    public function show(string $id): JsonResponse
    {
        try {
            $chain = $this->registry->load($id);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }

        return response()->json($chain->toArray());
    }

    /**
     * PUT /api/chains/{id}
     *
     * Body is the new chain document (same shape as the schema). Server
     * validates with `ChainSchemaValidator` before touching the file. The
     * `id` in the URL must match the `id` in the body so editors can't
     * accidentally overwrite a different chain.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $path = $this->registry->findPath($id);
        if ($path === null) {
            return response()->json(['message' => "No registered chain with id '{$id}'"], 404);
        }

        $payload = $request->json()->all();
        if (! is_array($payload)) {
            return response()->json([
                'message' => 'Chain payload must be a JSON object',
                'errors' => ['body' => ['Expected an object']],
            ], 422);
        }

        if (! isset($payload['id']) || $payload['id'] !== $id) {
            return response()->json([
                'message' => 'Chain id in body must match the URL id',
                'errors' => ['id' => ['Mismatched chain id']],
            ], 422);
        }

        [$ok, $error] = ChainSchemaValidator::validate($payload);
        if (! $ok) {
            return response()->json([
                'message' => "Chain failed schema validation: {$error}",
                'errors' => ['schema' => [$error]],
            ], 422);
        }

        // Canonical write format is JSON. If the source file is YAML, we
        // write to a sibling `.json` and tell the caller; the registry
        // entry continues to point at the YAML so the round-trip is
        // explicit rather than silently lossy.
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $warning = null;
        if ($extension === 'json') {
            $writePath = $path;
        } else {
            $writePath = preg_replace('/\.(yml|yaml)$/i', '.json', $path) ?? $path.'.json';
            $warning = 'Source file was YAML; saved as JSON at '.basename((string) $writePath).'. Update postman-clone.chains to use the new path.';
        }

        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            return response()->json(['message' => 'Failed to encode chain as JSON'], 500);
        }

        $written = @file_put_contents((string) $writePath, $encoded.PHP_EOL);
        if ($written === false) {
            return response()->json(['message' => "Failed to write chain to {$writePath}"], 500);
        }

        return response()->json([
            'data' => $payload,
            'warning' => $warning,
        ]);
    }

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
