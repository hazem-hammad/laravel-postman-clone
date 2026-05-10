<?php

namespace HazemHammad\PostmanClone\Http\Controllers;

use GuzzleHttp\Client;
use HazemHammad\PostmanClone\Exceptions\UnresolvedVariableException;
use HazemHammad\PostmanClone\Http\Requests\PreviewRequestPayload;
use HazemHammad\PostmanClone\Http\Requests\RunRequestPayload;
use HazemHammad\PostmanClone\Services\Environments\EnvironmentResolver;
use HazemHammad\PostmanClone\Services\Execution\RequestExecutor;
use HazemHammad\PostmanClone\Services\Execution\VariableSubstitutor;
use HazemHammad\PostmanClone\Services\History\HistoryRecorder;
use HazemHammad\PostmanClone\Support\SecretMasker;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

class RequestRunnerController extends Controller
{
    public function __construct(
        private readonly EnvironmentResolver $resolver,
        private readonly VariableSubstitutor $substitutor,
        private readonly HistoryRecorder $recorder,
    ) {
    }

    public function store(RunRequestPayload $request): JsonResponse
    {
        $payload = $request->validated();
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
        } catch (UnresolvedVariableException $e) {
            return response()->json([
                'error' => ['kind' => 'unresolved_variable', 'missing' => $e->missing],
            ], 422);
        }

        $executor = new RequestExecutor(
            app(Client::class),
            config('postman-clone.execution'),
        );

        $result = $executor->execute([
            'method' => $payload['method'],
            'url' => $resolvedUrl,
            'headers' => $resolvedHeaders,
            'params' => $resolvedParams,
            'body_mode' => $payload['body_mode'] ?? null,
            'body' => $resolvedBody,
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
            if (preg_match_all('/\{\{\s*([a-zA-Z0-9_.\-]+)\s*\}\}/', $out, $m)) {
                foreach ($m[1] as $name) {
                    if (! in_array($name, $unresolved, true)) {
                        $unresolved[] = $name;
                    }
                }
            }
            return $out;
        };

        $resolvedUrl = $resolveOrCollect($payload['url']);
        $resolvedHeaders = $this->resolveKeyValueArray($payload['headers'] ?? [], $resolveOrCollect);
        $resolvedParams = $this->resolveKeyValueArray($payload['params'] ?? [], $resolveOrCollect);
        $body = $payload['body'] ?? null;
        $resolvedBody = is_string($body) ? $resolveOrCollect($body) : $body;

        return response()->json([
            // legacy field — keeps existing callers green
            'url' => SecretMasker::mask($resolvedUrl, $secrets),
            // new structured fields
            'resolved_url' => SecretMasker::mask($resolvedUrl, $secrets),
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
