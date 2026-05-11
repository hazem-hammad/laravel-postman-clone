<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Sharing\RunBundleExporter;
use HazemHammad\PostmanClone\Services\Sharing\RunBundleImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * v0.5.4 — `POST /api/runs/{id}/bundle/export`. Renders a `Run` to a
 * self-contained JSON bundle and returns it as a file download.
 *
 * The endpoint reuses the package's existing access gate stack
 * (registered on the route group in `routes/web.php`) — there is no
 * separate auth path for bundles.
 *
 * Why POST instead of GET? Triggering downloads from buttons that POST
 * keeps browsers from prefetching/caching the response if the URL is
 * shared, and lines up with the rest of the SPA's mutation routes that
 * pass through CSRF.
 */
class RunBundleController extends Controller
{
    public function __construct(
        private readonly RunBundleExporter $exporter = new RunBundleExporter(),
        private readonly RunBundleImporter $importer = new RunBundleImporter(),
    ) {}

    public function export(int $id): Response
    {
        $run = Run::find($id);
        if ($run === null) {
            abort(404);
        }

        $json = $this->exporter->export($run);
        $filename = "run-{$id}-bundle.json";

        return new Response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Length' => (string) strlen($json),
            // Bundles are reproductions of a single moment — no caching.
            'Cache-Control' => 'no-store, max-age=0',
        ]);
    }

    /**
     * v0.5.5 — `POST /api/bundles/import`. Accepts a multipart upload
     * containing the bundle JSON under field name `bundle`. Optional
     * `target_collection_id` nests the slice as a folder under that
     * collection's display name instead of creating a top-level entry.
     *
     * On success the SPA gets back the new collection id (with `imp:`
     * prefix), the rewritten request ids in document order, the run id
     * of the synthesised Run row, and the bundle's environment block
     * (informational — we never auto-apply env vars).
     *
     * Failure modes:
     *  - bad shape / bad version → 422
     *  - I/O error during write → propagated as a 500 by the framework
     */
    public function import(Request $request): JsonResponse
    {
        $file = $request->file('bundle');
        if ($file === null || !$file->isValid()) {
            return response()->json([
                'message' => 'Missing or invalid `bundle` upload.',
            ], 422);
        }

        $contents = (string) file_get_contents($file->getRealPath());

        $target = $request->input('target_collection_id');
        if ($target !== null && !is_string($target)) {
            $target = null;
        }
        if (is_string($target) && $target === '') {
            $target = null;
        }

        try {
            $result = $this->importer->import($contents, $target);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['bundle' => [$e->getMessage()]],
            ], 422);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['bundle_version' => [$e->getMessage()]],
            ], 422);
        }

        return response()->json([
            'collection_id' => $result['collection_id'],
            'request_ids' => $result['request_ids'],
            'run_id' => $result['run_id'],
            'env' => $this->importer->environment($contents),
        ]);
    }
}
