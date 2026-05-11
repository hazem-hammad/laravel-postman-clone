<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use GuzzleHttp\Client;
use HazemHammad\PostmanClone\Exceptions\UnresolvedVariableException;
use HazemHammad\PostmanClone\Http\Requests\PreviewRequestPayload;
use HazemHammad\PostmanClone\Http\Requests\RunRequestPayload;
use HazemHammad\PostmanClone\Services\Auth\OAuth2TokenCache;
use HazemHammad\PostmanClone\Services\Environments\EnvironmentResolver;
use HazemHammad\PostmanClone\Services\Execution\RequestExecutor;
use HazemHammad\PostmanClone\Services\Execution\VariableSubstitutor;
use HazemHammad\PostmanClone\Services\History\HistoryRecorder;
use HazemHammad\PostmanClone\Support\SecretMasker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;

class RequestRunnerController extends Controller
{
    public function __construct(
        private readonly EnvironmentResolver $resolver,
        private readonly VariableSubstitutor $substitutor,
        private readonly HistoryRecorder $recorder,
    ) {
    }

    public function store(Request $request): JsonResponse
    {
        // Multipart path: form-data with file rows or a binary body. The SPA
        // sends the run as multipart with a JSON-encoded `payload` form
        // field plus uploaded files keyed by `body`/`body.<index>`. The
        // controller substitutes uploaded-file paths back into the body
        // before validating and forwarding to the executor.
        $payload = $request->isJson()
            ? $request->json()->all()
            : $this->mergeMultipartPayload($request);

        // Cast Validator::make's input from mixed for static analysis sake.
        if (! is_array($payload)) {
            return response()->json(['message' => 'Invalid payload'], 422);
        }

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
         *   environment_id?:?string,
         *   collection_id?:?string,
         *   request_id?:?string,
         *   request_name?:?string,
         *   assertions?:array<int, array<string, mixed>>|null
         * } $payload */
        $payload = $validator->validated();

        $envId = $payload['environment_id'] ?? null;
        $vars = $this->resolver->resolve($envId);
        $secrets = $envId !== null ? $this->resolver->secrets($envId) : [];

        try {
            $resolvedUrl = $this->substitutor->substitute($payload['url'], $vars);
            $resolvedHeaders = $this->substitutor->substituteArray($payload['headers'] ?? [], $vars);
            $resolvedParams = $this->substitutor->substituteArray($payload['params'] ?? [], $vars);
            $resolvedBody = is_string($payload['body'] ?? null)
                ? $this->substitutor->substitute($payload['body'], $vars)
                : ($payload['body'] ?? null);
            // Auth field values can carry `{{var}}` references too — a token
            // url, client id, or even the bearer token itself is the kind of
            // thing the user normally keeps in an env file. Substitute every
            // string scalar so the executor receives concrete values.
            $resolvedAuth = $this->resolveAuth($payload['auth'] ?? null, $vars);
        } catch (UnresolvedVariableException $e) {
            return response()->json([
                'error' => ['kind' => 'unresolved_variable', 'missing' => $e->missing],
            ], 422);
        }

        $executor = new RequestExecutor(
            app(Client::class),
            config('postman-clone.execution'),
            $this->oauthCache(),
        );

        $result = $executor->execute([
            'method' => $payload['method'],
            'url' => $resolvedUrl,
            'headers' => $resolvedHeaders,
            'params' => $resolvedParams,
            'body_mode' => $payload['body_mode'] ?? null,
            'body' => $resolvedBody,
            'auth' => $resolvedAuth,
            'assertions' => $payload['assertions'] ?? [],
        ]);

        $run = $this->recorder->record(
            rawPayload: [
                'collection_id' => $payload['collection_id'] ?? null,
                'request_id' => $payload['request_id'] ?? null,
                'request_name' => $payload['request_name'] ?? null,
                'environment_id' => $envId,
                'method' => $payload['method'],
                'url_raw' => $payload['url'],
                'url_resolved' => $resolvedUrl,
                'headers' => $resolvedHeaders,
                'params' => $resolvedParams,
                'body_mode' => $payload['body_mode'] ?? null,
                'body' => $resolvedBody,
                'auth' => $resolvedAuth,
            ],
            secrets: $secrets,
            result: $result,
        );

        return response()->json([
            'run_id' => $run->id,
            'result' => $result->toArray(),
        ]);
    }

    public function preview(PreviewRequestPayload $request): JsonResponse
    {
        /** @var array{url: string, environment_id?: string|null, headers?: array<int, array{key: string, value?: string|null}>|null, params?: array<int, array{key: string, value?: string|null}>|null, body?: mixed} $payload */
        $payload = $request->validated();
        $envId = $payload['environment_id'] ?? null;
        $vars = $this->resolver->resolve($envId);
        $secrets = $envId !== null ? $this->resolver->secrets($envId) : [];
        /** @var array<int, string> $unresolved */
        $unresolved = [];

        $resolveOrCollect = function (string $value) use ($vars, &$unresolved): string {
            try {
                $out = $this->substitutor->substitute($value, $vars);
            } catch (UnresolvedVariableException $e) {
                foreach ($e->missing as $name) {
                    if (! in_array($name, $unresolved, true)) {
                        $unresolved[] = $name;
                    }
                }
                return $value;
            }
            // Catch leftover `{{name}}` tokens after a cycle bailout — these
            // resolved to themselves so the substitutor returns without
            // throwing, but they are still unresolved from the caller's view.
            foreach (VariableSubstitutor::findUnresolved($out) as $name) {
                if (! in_array($name, $unresolved, true)) {
                    $unresolved[] = $name;
                }
            }
            return $out;
        };

        $resolvedUrl = $resolveOrCollect($payload['url']);
        $resolvedHeaders = $this->resolveKeyValueArray($payload['headers'] ?? [], $resolveOrCollect);
        $resolvedParams = $this->resolveKeyValueArray($payload['params'] ?? [], $resolveOrCollect);
        $body = $payload['body'] ?? null;
        $resolvedBody = is_string($body) ? $resolveOrCollect($body) : $body;

        $maskedUrl = SecretMasker::mask($resolvedUrl, $secrets);

        return response()->json([
            // legacy field — keeps existing callers green
            'url' => $maskedUrl,
            // new structured fields
            'resolved_url' => $maskedUrl,
            'masked_headers' => $this->maskKeyValueArray($resolvedHeaders, $secrets),
            'masked_params' => $this->maskKeyValueArray($resolvedParams, $secrets),
            'masked_body' => is_string($resolvedBody) ? SecretMasker::mask($resolvedBody, $secrets) : $resolvedBody,
            'unresolved_keys' => $unresolved,
        ]);
    }

    /**
     * @param array<int, array{key: string, value?: string|null}> $rows
     * @param callable(string): string $resolve
     * @return array<int, array{key: string, value: string|null}>
     */
    private function resolveKeyValueArray(array $rows, callable $resolve): array
    {
        return array_map(
            /**
             * @param array{key: string, value?: string|null} $r
             * @return array{key: string, value: string|null}
             */
            fn(array $r): array => [
                'key' => $resolve($r['key']),
                'value' => isset($r['value']) ? $resolve((string) $r['value']) : null,
            ],
            $rows,
        );
    }

    /**
     * Decode the multipart `payload` form field and substitute uploaded-file
     * paths into the request body. The SPA sends file rows / binary bodies
     * with placeholder values of the form `file:<key>` (e.g. `file:body`,
     * `file:1`); this helper resolves each placeholder against the
     * `$request->files` map and replaces it with the file's real
     * filesystem path so the executor can stream it as-is.
     *
     * @return array<string, mixed>
     */
    private function mergeMultipartPayload(Request $request): array
    {
        $raw = $request->input('payload');
        if (! is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, associative: true);
        if (! is_array($decoded)) {
            return [];
        }
        /** @var array<string, mixed> $decoded */

        $files = $request->file('body');

        $resolveFileRef = function (mixed $value) use ($files): mixed {
            if (! is_string($value) || ! str_starts_with($value, 'file:')) {
                return $value;
            }
            $ref = substr($value, 5);
            // Single file (binary mode) — `body` field is the upload directly.
            if ($ref === 'body' && $files instanceof UploadedFile) {
                return $files->getRealPath();
            }
            // Indexed map (form-data file rows) — `body[<index>]` array.
            if (is_array($files) && isset($files[$ref]) && $files[$ref] instanceof UploadedFile) {
                return $files[$ref]->getRealPath();
            }
            return $value;
        };

        $bodyMode = $decoded['body_mode'] ?? null;
        $body = $decoded['body'] ?? null;

        if ($bodyMode === 'binary') {
            $decoded['body'] = $resolveFileRef($body);
        } elseif ($bodyMode === 'form-data' && is_array($body)) {
            /** @var array<int, array<string, mixed>> $body */
            $decoded['body'] = array_map(
                function (array $row) use ($resolveFileRef): array {
                    if (($row['type'] ?? null) === 'file') {
                        $row['value'] = $resolveFileRef($row['value'] ?? null);
                    }
                    return $row;
                },
                $body,
            );
        }

        return $decoded;
    }

    /**
     * Substitute `{{var}}` tokens through every string scalar in the auth
     * dict so the executor sees concrete values. Non-string fields pass
     * through untouched (`type` is the only required field; other keys
     * may be absent depending on scheme).
     *
     * @param array<string, mixed>|null $auth
     * @param array<string, array{value:string,is_secret:bool,source:string}> $vars
     * @return array<string, mixed>|null
     */
    private function resolveAuth(?array $auth, array $vars): ?array
    {
        if ($auth === null) {
            return null;
        }
        $out = $auth;
        foreach ($auth as $key => $value) {
            if (is_string($value)) {
                $out[$key] = $this->substitutor->substitute($value, $vars);
            }
        }
        /** @var array<string, mixed> $out */
        return $out;
    }

    /**
     * Lazy `OAuth2TokenCache` factory. We instantiate fresh on every
     * `/runs` call rather than wiring through the container because the
     * cache is purely file-backed; there's no shared in-memory state.
     */
    private function oauthCache(): OAuth2TokenCache
    {
        $path = storage_path('postman-clone/oauth-tokens.json');
        return new OAuth2TokenCache($path);
    }

    /**
     * @param array<int, array{key: string, value: string|null}> $rows
     * @param array<int, string> $secrets
     * @return array<int, array{key: string, value: string|null}>
     */
    private function maskKeyValueArray(array $rows, array $secrets): array
    {
        return array_map(
            /**
             * @param array{key: string, value: string|null} $r
             * @return array{key: string, value: string|null}
             */
            fn(array $r): array => [
                'key' => $r['key'],
                'value' => $r['value'] !== null ? SecretMasker::mask($r['value'], $secrets) : null,
            ],
            $rows,
        );
    }
}
