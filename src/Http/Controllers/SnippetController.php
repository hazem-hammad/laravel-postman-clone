<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Http\Requests\RunRequestPayload;
use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Environments\EnvironmentResolver;
use HazemHammad\PostmanClone\Services\Execution\VariableSubstitutor;
use HazemHammad\PostmanClone\Services\Snippets\SnippetRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;

/**
 * v0.5.6 — `POST /api/run/snippet`. Mirrors `CurlController`: takes either a
 * `run_id` (render from a stored Run) or an ad-hoc request draft, plus a
 * `language` selector that picks the generator from `SnippetRegistry`.
 *
 * Returns `{ snippet: string }`. The SPA's CopyMenu calls this per-language
 * when the user picks one from the "Copy as snippet" dropdown.
 */
class SnippetController extends Controller
{
    public function __construct(
        private readonly SnippetRegistry $registry,
        private readonly EnvironmentResolver $resolver,
        private readonly VariableSubstitutor $substitutor,
    ) {
    }

    public function render(Request $request): JsonResponse
    {
        $payload = $request->isJson() ? $request->json()->all() : $request->all();
        if (!is_array($payload)) {
            return response()->json(['message' => 'Invalid payload'], 422);
        }

        $language = $payload['language'] ?? null;
        if (!is_string($language) || $language === '') {
            return response()->json(['message' => 'Missing language'], 422);
        }

        // Resolve the generator up front — bad id should 422, not 500.
        try {
            $generator = $this->registry->find($language);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $includeSecrets = (bool) ($payload['include_secrets'] ?? false);

        // Branch A: render from a stored Run by id. The Run's
        // `request_payload_json` already carries the masked, fully-resolved
        // request, so the generator never sees real secret values — same
        // contract `CurlRenderer::renderFromRun()` honours.
        if (isset($payload['run_id'])) {
            $run = Run::find((int) $payload['run_id']);
            if ($run === null) {
                return response()->json(['message' => 'Run not found'], 404);
            }
            $reqArr = $this->runToRequest($run);
            return response()->json([
                'snippet' => $generator->render($reqArr, [], $includeSecrets),
            ]);
        }

        // Branch B: ad-hoc draft — same validation rules as the runner
        // endpoint so the SPA can hand the in-flight tab payload over
        // unchanged.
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
         *   environment_id?:?string
         * } $validated */
        $validated = $validator->validated();

        $envId = $validated['environment_id'] ?? null;
        $vars = $this->resolver->resolve($envId);
        $secrets = $envId !== null ? $this->resolver->secrets($envId) : [];

        $resolve = function (string $value) use ($vars): string {
            try {
                return $this->substitutor->substitute($value, $vars);
            } catch (\Throwable) {
                return $value;
            }
        };

        $resolvedUrl = $resolve($validated['url']);
        $resolvedHeaders = $this->resolveRows($validated['headers'] ?? [], $resolve);
        $resolvedParams = $this->resolveRows($validated['params'] ?? [], $resolve);
        $resolvedBody = is_string($validated['body'] ?? null)
            ? $resolve($validated['body'])
            : ($validated['body'] ?? null);
        $resolvedAuth = $this->resolveAuth($validated['auth'] ?? null, $resolve);

        $reqArr = [
            'method' => $validated['method'],
            'url' => $resolvedUrl,
            'headers' => $resolvedHeaders,
            'params' => $resolvedParams,
            'body_mode' => $validated['body_mode'] ?? null,
            'body' => $resolvedBody,
            'auth' => $resolvedAuth,
        ];

        return response()->json([
            'snippet' => $generator->render($reqArr, $secrets, $includeSecrets),
        ]);
    }

    /**
     * @return array{
     *   method: string,
     *   url: string,
     *   headers: array<int, array{key: string, value: string, disabled: bool}>,
     *   params: array<int, array{key: string, value: string, disabled: bool}>,
     *   body_mode: ?string,
     *   body: mixed,
     *   auth: array<string, mixed>|null,
     *   run_id: int,
     * }
     */
    private function runToRequest(Run $run): array
    {
        $payload = $run->request_payload_json ?? [];

        /** @var array<int, array{key: string, value?: ?string, disabled?: bool}> $headers */
        $headers = is_array($payload['headers'] ?? null) ? $payload['headers'] : [];
        /** @var array<string, mixed>|null $auth */
        $auth = is_array($payload['auth'] ?? null) ? $payload['auth'] : null;

        return [
            'method' => $run->method,
            // `url_resolved` already has variables expanded + query params
            // baked in by the executor, mirroring CurlRenderer.
            'url' => $run->url_resolved !== '' ? $run->url_resolved : $run->url_raw,
            'headers' => array_map(
                fn (array $r): array => [
                    'key' => (string) $r['key'],
                    'value' => (string) ($r['value'] ?? ''),
                    'disabled' => (bool) ($r['disabled'] ?? false),
                ],
                $headers,
            ),
            // No re-appending of params — already in the resolved URL.
            'params' => [],
            'body_mode' => isset($payload['body_mode']) && is_string($payload['body_mode']) ? $payload['body_mode'] : null,
            'body' => $payload['body'] ?? null,
            'auth' => $auth,
            'run_id' => (int) $run->id,
        ];
    }

    /**
     * @param array<int, array{key: string, value?: ?string, disabled?: bool}> $rows
     * @param callable(string): string $resolve
     * @return array<int, array{key: string, value: string, disabled: bool}>
     */
    private function resolveRows(array $rows, callable $resolve): array
    {
        return array_map(
            fn (array $r): array => [
                'key' => $resolve($r['key']),
                'value' => $resolve((string) ($r['value'] ?? '')),
                'disabled' => (bool) ($r['disabled'] ?? false),
            ],
            $rows,
        );
    }

    /**
     * @param array<string, mixed>|null $auth
     * @param callable(string): string $resolve
     * @return array<string, mixed>|null
     */
    private function resolveAuth(?array $auth, callable $resolve): ?array
    {
        if ($auth === null) {
            return null;
        }
        $out = $auth;
        foreach ($auth as $key => $value) {
            if (is_string($value)) {
                $out[$key] = $resolve($value);
            }
        }
        return $out;
    }
}
