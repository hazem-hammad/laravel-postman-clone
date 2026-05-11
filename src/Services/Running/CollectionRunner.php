<?php

namespace HazemHammad\PostmanClone\Services\Running;

use GuzzleHttp\Client;
use HazemHammad\PostmanClone\Exceptions\UnresolvedVariableException;
use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Auth\OAuth2TokenCache;
use HazemHammad\PostmanClone\Services\Collections\CollectionLoader;
use HazemHammad\PostmanClone\Services\Collections\CollectionRegistry;
use HazemHammad\PostmanClone\Services\Collections\Dto\Collection;
use HazemHammad\PostmanClone\Services\Collections\Dto\Folder;
use HazemHammad\PostmanClone\Services\Collections\Dto\Request;
use HazemHammad\PostmanClone\Services\Environments\EnvironmentResolver;
use HazemHammad\PostmanClone\Services\Execution\RequestExecutor;
use HazemHammad\PostmanClone\Services\Execution\VariableSubstitutor;
use HazemHammad\PostmanClone\Services\History\HistoryRecorder;
use HazemHammad\PostmanClone\Services\Reporting\ReporterInterface;
use HazemHammad\PostmanClone\Services\Running\Filters\RequestFilter;

/**
 * v0.4.1 — drives a flat list of requests resolved from a collection
 * (or a sub-folder) through `RequestExecutor` + `AssertionEvaluator`,
 * persists each via `HistoryRecorder` (tying the run back to its parent
 * session via `run_session_id`), and streams lifecycle events to an
 * optional `ReporterInterface`.
 *
 * Note: `CollectionRunner` does NOT create the `RunSession` row — that
 * happens up in the controller/CLI layer so the caller can hand the id
 * back to the client before the run starts. The runner accepts an
 * existing `RunSession` and mutates it as work progresses.
 */
class CollectionRunner
{
    public function __construct(
        private readonly CollectionRegistry $registry,
        private readonly CollectionLoader $loader,
        private readonly EnvironmentResolver $envResolver,
        private readonly VariableSubstitutor $substitutor,
        private readonly HistoryRecorder $recorder,
        private readonly Client $http,
    ) {
    }

    public function run(RunSession $session, RunSessionDto $dto, ?ReporterInterface $reporter = null): RunSession
    {
        $reporter?->open($session);

        $session->status = 'running';
        $session->started_at = now();
        $session->save();

        $reporter?->event('session.started', [
            'session_id' => $session->id,
            'collection_id' => $dto->collectionId,
            'folder_id' => $dto->folderId,
            'environment_id' => $dto->environmentId,
        ]);

        $requests = $this->resolveRequests($dto);
        $filter = new RequestFilter($dto->filter);

        $baseVars = $this->envResolver->resolve($dto->environmentId);
        $secrets = $dto->environmentId !== null ? $this->envResolver->secrets($dto->environmentId) : [];

        // v0.4.7 — if a CSV/JSON data file was provided, each row drives one
        // iteration and `--iterations` is ignored (the row count IS the
        // iteration count, matching Newman's `--iteration-data` semantics).
        $dataRows = $dto->dataRows !== [] ? $dto->dataRows : $dto->iterationData;
        $iterations = $dataRows !== [] ? count($dataRows) : max(1, $dto->iterations);
        $executor = new RequestExecutor(
            $this->http,
            config('postman-clone.execution'),
            $this->oauthCache(),
        );

        $aborted = false;
        $anyFailed = false;

        for ($iter = 0; $iter < $iterations; $iter++) {
            // Build the per-iteration variable map: base env vars plus any
            // data-row values overlaid as transient overrides. Data-row
            // values win over env vars by design — that's the whole point
            // of "run this request 20 times with these 20 logins". Cleared
            // implicitly by the outer loop reusing $baseVars next pass.
            $vars = $baseVars;
            if (isset($dataRows[$iter])) {
                foreach ($dataRows[$iter] as $key => $value) {
                    if (! is_string($key)) {
                        continue;
                    }
                    $vars[$key] = [
                        'value' => is_scalar($value) ? (string) $value : json_encode($value),
                        'is_secret' => false,
                        'source' => 'iteration',
                    ];
                }
            }

            foreach ($requests as $index => $request) {
                // DB-backed abort check — `DELETE /api/run-sessions/{id}`
                // flips status to `aborted`; we poll between requests so
                // an in-flight HTTP call still completes its current step
                // but no new ones leave the executor.
                $fresh = RunSession::on($session->getConnectionName())->find($session->id);
                if ($fresh && $fresh->status === 'aborted') {
                    $aborted = true;
                    break 2;
                }

                if (! $filter->matches($request)) {
                    $session->skipped++;
                    $session->total++;
                    $session->save();
                    $reporter?->event('request.skipped', [
                        'index' => $index,
                        'iteration' => $iter,
                        'request_id' => $request->id,
                        'request_name' => $request->name,
                    ]);
                    continue;
                }

                $reporter?->event('request.started', [
                    'index' => $index,
                    'iteration' => $iter,
                    'request_id' => $request->id,
                    'request_name' => $request->name,
                    'method' => $request->method,
                    'url' => $request->url,
                ]);

                try {
                    $resolvedUrl = $this->substitutor->substitute($request->url, $vars);
                    $resolvedHeaders = $this->substitutor->substituteArray($request->headers, $vars);
                    $resolvedParams = $this->substitutor->substituteArray($request->params, $vars);
                    $resolvedBody = is_string($request->body)
                        ? $this->substitutor->substitute($request->body, $vars)
                        : $request->body;
                    $resolvedAuth = $this->resolveAuth($request->auth, $vars);
                } catch (UnresolvedVariableException $e) {
                    // Surface unresolved-variable failures as session-level
                    // "failed" outcomes — they are user errors, not infra
                    // errors, and the CLI/CI consumer needs to see them
                    // counted in the totals just like assertion failures.
                    $session->total++;
                    $session->failed++;
                    $anyFailed = true;
                    $session->save();
                    $reporter?->event('request.finished', [
                        'index' => $index,
                        'iteration' => $iter,
                        'request_id' => $request->id,
                        'request_name' => $request->name,
                        'ok' => false,
                        'error_kind' => 'unresolved_variable',
                        'error_message' => 'Missing: ' . implode(', ', $e->missing),
                    ]);
                    if ($dto->bail) {
                        break 2;
                    }
                    continue;
                }

                $result = $executor->execute([
                    'method' => $request->method,
                    'url' => $resolvedUrl,
                    'headers' => $resolvedHeaders,
                    'params' => $resolvedParams,
                    'body_mode' => $request->bodyMode,
                    'body' => $resolvedBody,
                    'auth' => $resolvedAuth,
                    'assertions' => $request->assertions,
                ]);

                $run = $this->recorder->record(
                    rawPayload: [
                        'run_session_id' => $session->id,
                        'collection_id' => $dto->collectionId,
                        'request_id' => $request->id,
                        'request_name' => $request->name,
                        'environment_id' => $dto->environmentId,
                        'method' => $request->method,
                        'url_raw' => $request->url,
                        'url_resolved' => $resolvedUrl,
                        'headers' => $resolvedHeaders,
                        'params' => $resolvedParams,
                        'body_mode' => $request->bodyMode,
                        'body' => $resolvedBody,
                        'auth' => $resolvedAuth,
                    ],
                    secrets: $secrets,
                    result: $result,
                );

                $ok = $this->isOk($result);
                $session->total++;
                if ($ok) {
                    $session->passed++;
                } else {
                    $session->failed++;
                    $anyFailed = true;
                }
                $session->save();

                $reporter?->event('request.finished', [
                    'index' => $index,
                    'iteration' => $iter,
                    'request_id' => $request->id,
                    'request_name' => $request->name,
                    'run_id' => $run->id,
                    'ok' => $ok,
                    'response_status' => $result->status,
                    'timing_ms' => $result->timingMs,
                    'error_kind' => $result->errorKind,
                    'evaluation' => $result->evaluation?->toArray(),
                ]);

                if ($dto->bail && ! $ok) {
                    break 2;
                }
            }
        }

        $session->status = $aborted ? 'aborted' : ($anyFailed ? 'failed' : 'passed');
        $session->ended_at = now();
        $session->summary_json = [
            'total' => $session->total,
            'passed' => $session->passed,
            'failed' => $session->failed,
            'skipped' => $session->skipped,
            'status' => $session->status,
        ];
        $session->save();

        $reporter?->event('session.finished', [
            'session_id' => $session->id,
            'status' => $session->status,
            'total' => $session->total,
            'passed' => $session->passed,
            'failed' => $session->failed,
            'skipped' => $session->skipped,
        ]);
        $reporter?->close();

        return $session;
    }

    /**
     * Resolve the request list for a session DTO: load the collection,
     * walk into the named folder (when one is given), then flatten the
     * resulting tree depth-first into a list of `Request` DTOs.
     *
     * @return array<int, Request>
     */
    protected function resolveRequests(RunSessionDto $dto): array
    {
        $entry = $this->registry->find($dto->collectionId);
        if ($entry === null || $entry['missing']) {
            return [];
        }
        $collection = $this->loader->load($entry['path']);

        $items = $collection->items;
        if ($dto->folderId !== null) {
            $folder = $this->findFolder($items, $dto->folderId);
            $items = $folder?->items ?? [];
        }

        return $this->flattenRequests($items);
    }

    /**
     * @param array<int, Folder|Request> $items
     * @return array<int, Request>
     */
    protected function flattenRequests(array $items): array
    {
        $out = [];
        foreach ($items as $node) {
            if ($node instanceof Request) {
                $out[] = $node;
            } elseif ($node instanceof Folder) {
                foreach ($this->flattenRequests($node->items) as $r) {
                    $out[] = $r;
                }
            }
        }
        return $out;
    }

    /**
     * @param array<int, Folder|Request> $items
     */
    protected function findFolder(array $items, string $folderId): ?Folder
    {
        foreach ($items as $node) {
            if ($node instanceof Folder) {
                if ($node->id === $folderId) {
                    return $node;
                }
                $deeper = $this->findFolder($node->items, $folderId);
                if ($deeper !== null) {
                    return $deeper;
                }
            }
        }
        return null;
    }

    /**
     * `ok` is the same notion the SPA shows in the response viewer: a
     * non-network-error response whose evaluation (if any) passed. A 4xx
     * with no assertions still counts as `ok` because the user didn't
     * declare an expectation — the runner mirrors the per-request page
     * exactly so users don't get surprised by different verdicts.
     */
    protected function isOk(\HazemHammad\PostmanClone\Services\Execution\ResultDto $result): bool
    {
        if ($result->errorKind !== null) {
            return false;
        }
        if ($result->evaluation !== null) {
            return $result->evaluation->passed();
        }
        return true;
    }

    /**
     * Substitute `{{var}}` tokens through every string scalar in the auth
     * dict. Same shape as `RequestRunnerController::resolveAuth`; lifted
     * here so the runner stays self-contained.
     *
     * @param array<string, mixed>|null $auth
     * @param array<string, array{value:string,is_secret:bool,source:string}> $vars
     * @return array<string, mixed>|null
     */
    protected function resolveAuth(?array $auth, array $vars): ?array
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

    protected function oauthCache(): OAuth2TokenCache
    {
        return new OAuth2TokenCache(storage_path('postman-clone/oauth-tokens.json'));
    }
}
