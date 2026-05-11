<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use HazemHammad\PostmanClone\Http\Requests\RunRequestPayload;
use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Environments\EnvironmentResolver;
use HazemHammad\PostmanClone\Services\Execution\VariableSubstitutor;
use HazemHammad\PostmanClone\Services\Sharing\CurlRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;

/**
 * `POST /api/run/curl` — render a curl string for a stored Run or for an
 * ad-hoc request draft (same shape as `/api/runs`). The SPA's CopyMenu
 * calls this so masking + variable resolution happens server-side, in the
 * same renderer that v0.5.3 will use to embed curl in GitHub issue bodies.
 */
class CurlController extends Controller
{
    public function __construct(
        private readonly CurlRenderer $renderer,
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
        $includeSecrets = (bool) ($payload['include_secrets'] ?? false);

        // Branch A: render from a stored Run by id.
        if (isset($payload['run_id'])) {
            $run = Run::find((int) $payload['run_id']);
            if ($run === null) {
                return response()->json(['message' => 'Run not found'], 404);
            }
            return response()->json([
                'curl' => $this->renderer->renderFromRun($run, $includeSecrets),
            ]);
        }

        // Branch B: render from an ad-hoc draft — same validation rules as
        // the runner endpoint so the SPA can hand the in-flight tab payload
        // over unchanged.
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
         * } $payload */
        $payload = $validator->validated();

        $envId = $payload['environment_id'] ?? null;
        $vars = $this->resolver->resolve($envId);
        $secrets = $envId !== null ? $this->resolver->secrets($envId) : [];

        // Best-effort substitution — if a variable doesn't resolve we leave
        // the `{{token}}` token in place (mirroring buildCurl's old offline
        // behaviour) rather than 422'ing.
        $resolve = function (string $value) use ($vars): string {
            try {
                return $this->substitutor->substitute($value, $vars);
            } catch (\Throwable) {
                return $value;
            }
        };

        $resolvedUrl = $resolve($payload['url']);
        $resolvedHeaders = $this->resolveRows($payload['headers'] ?? [], $resolve);
        $resolvedParams = $this->resolveRows($payload['params'] ?? [], $resolve);
        $resolvedBody = is_string($payload['body'] ?? null)
            ? $resolve($payload['body'])
            : ($payload['body'] ?? null);
        $resolvedAuth = $this->resolveAuth($payload['auth'] ?? null, $resolve);

        $curl = $this->renderer->renderFromArray(
            method: $payload['method'],
            url: $resolvedUrl,
            headers: $resolvedHeaders,
            params: $resolvedParams,
            bodyMode: $payload['body_mode'] ?? null,
            body: $resolvedBody,
            auth: $resolvedAuth,
            secrets: $secrets,
            includeSecrets: $includeSecrets,
        );

        return response()->json(['curl' => $curl]);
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
