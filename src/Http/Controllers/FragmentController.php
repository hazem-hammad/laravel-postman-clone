<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Http\Requests\RunRequestPayload;
use HazemHammad\PostmanClone\Services\Collections\CollectionLoader;
use HazemHammad\PostmanClone\Services\Collections\CollectionRegistry;
use HazemHammad\PostmanClone\Services\Collections\Dto\Folder;
use HazemHammad\PostmanClone\Services\Collections\Dto\Request as RequestDto;
use HazemHammad\PostmanClone\Services\Sharing\PostmanFragmentExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;

/**
 * v0.5.7 — `POST /api/requests/postman-fragment`. Returns a single-request
 * Postman v2.1 JSON fragment for the active editor tab (ad-hoc draft) or
 * for a known collection-resident request (by `collection_id` + `request_id`).
 *
 * Two-branch design mirrors `CurlController` so both clipboard actions in
 * the SPA's CopyMenu can flow through the same envelope shape.
 */
class FragmentController extends Controller
{
    public function __construct(
        private readonly PostmanFragmentExporter $exporter = new PostmanFragmentExporter(),
        private readonly CollectionRegistry $collections = new CollectionRegistry(),
        private readonly CollectionLoader $loader = new CollectionLoader(),
    ) {}

    public function store(Request $request): JsonResponse
    {
        $payload = $request->isJson() ? $request->json()->all() : $request->all();
        if (!is_array($payload)) {
            return response()->json(['message' => 'Invalid payload'], 422);
        }

        // Branch A: resolve from a known collection-resident request.
        $collectionId = $payload['collection_id'] ?? null;
        $requestId = $payload['request_id'] ?? null;
        if (is_string($collectionId) && $collectionId !== ''
            && is_string($requestId) && $requestId !== ''
            && empty($payload['url'])
        ) {
            $entry = $this->collections->find($collectionId);
            if ($entry === null || !empty($entry['missing'])) {
                return response()->json(['message' => 'Collection not found'], 404);
            }
            try {
                $collection = $this->loader->load($entry['path']);
            } catch (\Throwable $e) {
                return response()->json(['message' => 'Collection unreadable: ' . $e->getMessage()], 422);
            }
            $found = $this->findRequest($collection->items, $requestId);
            if ($found === null) {
                return response()->json(['message' => 'Request not found in collection'], 404);
            }
            return response()->json([
                'fragment' => $this->exporter->export($found),
            ]);
        }

        // Branch B: ad-hoc draft (same shape as the runner endpoint).
        $validator = Validator::make($payload, (new RunRequestPayload())->rules());
        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }
        /** @var array{
         *   method:string,
         *   url:string,
         *   headers?:array<int, array{key:string,value:string,disabled?:bool}>|null,
         *   params?:array<int, array{key:string,value:string,disabled?:bool}>|null,
         *   body_mode?:?string,
         *   body?:mixed,
         *   auth?:?array<string, mixed>,
         *   assertions?:array<int, array<string, mixed>>|null,
         *   request_name?:?string
         * } $validated */
        $validated = $validator->validated();

        $dto = new RequestDto(
            id: 'draft',
            name: (string) ($validated['request_name'] ?? 'Request'),
            method: $validated['method'],
            url: $validated['url'],
            headers: array_map(
                fn (array $r): array => [
                    'key' => (string) $r['key'],
                    'value' => (string) $r['value'],
                    'disabled' => (bool) ($r['disabled'] ?? false),
                ],
                $validated['headers'] ?? [],
            ),
            params: array_map(
                fn (array $r): array => [
                    'key' => (string) $r['key'],
                    'value' => (string) $r['value'],
                    'disabled' => (bool) ($r['disabled'] ?? false),
                ],
                $validated['params'] ?? [],
            ),
            bodyMode: $validated['body_mode'] ?? null,
            body: $validated['body'] ?? null,
            auth: $validated['auth'] ?? null,
            assertions: array_values($validated['assertions'] ?? []),
        );

        return response()->json([
            'fragment' => $this->exporter->export($dto),
        ]);
    }

    /**
     * Recursive lookup — collections can nest folders arbitrarily deep,
     * so we walk the tree until we find the matching request id.
     *
     * @param array<int, Folder|RequestDto> $items
     */
    protected function findRequest(array $items, string $id): ?RequestDto
    {
        foreach ($items as $item) {
            if ($item instanceof RequestDto && $item->id === $id) {
                return $item;
            }
            if ($item instanceof Folder) {
                $found = $this->findRequest($item->items, $id);
                if ($found !== null) {
                    return $found;
                }
            }
        }
        return null;
    }
}
