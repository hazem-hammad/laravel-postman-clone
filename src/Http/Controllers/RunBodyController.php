<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Storage\ResponseBodyStreamer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * v0.7.3 — paginated read endpoint for streamed response bodies.
 *
 * Companion to `RequestExecutor`'s disk-spill path. When a Run's
 * `response_body_path` is set, the SPA fetches the body in 64 KB
 * windows here instead of loading the row's `response_body` text
 * (which is null for streamed rows). For small in-memory rows the
 * controller returns the entire `response_body` so the SPA can use a
 * single code path for both.
 */
class RunBodyController extends Controller
{
    public function __construct(private readonly ResponseBodyStreamer $streamer)
    {
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $run = Run::find($id);
        if ($run === null) {
            abort(404);
        }

        $offset = max(0, (int) $request->input('offset', 0));
        $length = max(1, (int) $request->input('length', 65536));

        $path = $run->response_body_path;
        if ($path !== null && $path !== '') {
            $chunk = $this->streamer->read($path, $offset, $length);
            if ($chunk === null) {
                // Path recorded but the file is gone (history retention,
                // manual cleanup, ...). Surface as 410 — the run row is
                // still there, just the body asset is not.
                abort(410, 'response body file is no longer available');
            }
            return response()->json($chunk);
        }

        // Small bodies live in `response_body`; return the same envelope
        // shape so the SPA's pagination loop works for both cases.
        $body = (string) ($run->response_body ?? '');
        $total = strlen($body);
        if ($offset >= $total) {
            return response()->json([
                'content' => '',
                'offset' => $offset,
                'length' => 0,
                'total_bytes' => $total,
                'eof' => true,
            ]);
        }
        $slice = substr($body, $offset, $length);
        return response()->json([
            'content' => $slice,
            'offset' => $offset,
            'length' => strlen($slice),
            'total_bytes' => $total,
            'eof' => ($offset + strlen($slice)) >= $total,
        ]);
    }
}
