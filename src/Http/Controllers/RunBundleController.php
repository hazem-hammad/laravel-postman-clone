<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Sharing\RunBundleExporter;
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
}
