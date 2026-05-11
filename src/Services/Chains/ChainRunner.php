<?php

namespace HazemHammad\PostmanClone\Services\Chains;

use GuzzleHttp\Client;
use HazemHammad\PostmanClone\Exceptions\UnresolvedVariableException;
use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Assertions\AssertionEvaluator;
use HazemHammad\PostmanClone\Services\Auth\OAuth2TokenCache;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\AssertStepRunner;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\DelayStepRunner;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\ExtractStepRunner;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\SetStepRunner;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\StepContext;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\StepOutcome;
use HazemHammad\PostmanClone\Services\Collections\CollectionLoader;
use HazemHammad\PostmanClone\Services\Collections\CollectionRegistry;
use HazemHammad\PostmanClone\Services\Collections\Dto\Folder;
use HazemHammad\PostmanClone\Services\Collections\Dto\Request as RequestDto;
use HazemHammad\PostmanClone\Services\Environments\EnvironmentResolver;
use HazemHammad\PostmanClone\Services\Execution\RequestExecutor;
use HazemHammad\PostmanClone\Services\Execution\ResultDto;
use HazemHammad\PostmanClone\Services\Execution\VariableSubstitutor;
use HazemHammad\PostmanClone\Services\History\HistoryRecorder;
use HazemHammad\PostmanClone\Services\Reporting\ReporterInterface;
use Throwable;

/**
 * v0.6.6 — orchestrates a `Chain` by dispatching each step to the right
 * type-specific runner. `request` steps go through the same v0.4
 * `RequestExecutor` + `AssertionEvaluator` path the collection runner
 * uses; the rest (`extract`, `set`, `assert`, `delay`) hand off to the
 * v0.6 step runners.
 *
 * Variable scoping: each chain run gets its own `ChainVariableScope`,
 * seeded with the resolved environment vars (config + overrides). `set`
 * and `extract` steps write into the chain-local overlay; the scope is
 * GC'd at the end of the run so chains never leak state into one
 * another.
 *
 * Failure handling: every step's outcome is run through its
 * `FailurePolicy`. `stop` aborts the chain immediately; `continue`
 * records the failure and moves on; `retry` re-runs the step up to
 * `max` times with exponential backoff. Each retry attempt of a
 * `request` step writes its own `Run` row, so the history viewer can
 * show all attempts.
 *
 * Reporter events:
 *   - `session.started`     — fires once per chain run.
 *   - `step.started`        — fires before each step (every retry attempt).
 *   - `step.finished`       — fires after each step (per attempt; final
 *                             `ok` reflects retry-resolved outcome).
 *   - `request.started/finished` — emitted alongside `step.*` for `request`
 *                                  steps so JUnit/JSON reporters keep
 *                                  treating each HTTP call as a testcase
 *                                  without needing a chain-aware shape.
 *   - `session.finished`    — fires once with the final session totals.
 *
 * The `RunSession` row is created up the stack (controller / artisan)
 * just like CollectionRunner — the runner mutates it as work progresses
 * and stamps `summary_json.chain_id` so the history list can recognise
 * chain runs at a glance.
 */
class ChainRunner
{
    public function __construct(
        private readonly CollectionRegistry $registry,
        private readonly CollectionLoader $loader,
        private readonly EnvironmentResolver $envResolver,
        private readonly VariableSubstitutor $substitutor,
        private readonly HistoryRecorder $recorder,
        private readonly Client $http,
    ) {}

    public function run(Chain $chain, RunSession $session, ?ReporterInterface $reporter = null, ?string $environmentId = null): RunSession
    {
        $reporter?->open($session);

        $session->status = 'running';
        $session->started_at = now();
        $session->save();

        $envId = $environmentId ?? $chain->defaultEnvironment;
        $baseVars = $this->envResolver->resolve($envId);
        $secrets = $envId !== null ? $this->envResolver->secrets($envId) : [];

        // ChainVariableScope expects a flat string map; flatten the rich
        // env-resolver shape (value/is_secret/source) down to just values
        // so chain-local overlays compose with env values the same way
        // CollectionRunner's data-row overrides do.
        $flatBase = [];
        foreach ($baseVars as $name => $row) {
            $flatBase[$name] = $row['value'];
        }
        $scope = new ChainVariableScope($flatBase);
        $context = new StepContext(scope: $scope, lastResponse: null, stepOutputs: []);

        $reporter?->event('session.started', [
            'session_id' => $session->id,
            'chain_id' => $chain->id,
            'environment_id' => $envId,
        ]);

        $executor = new RequestExecutor(
            $this->http,
            config('postman-clone.execution'),
            $this->oauthCache(),
        );
        $evaluator = new AssertionEvaluator();

        // Pre-build the non-request runners; they're stateless across
        // steps so one instance per chain is fine.
        $extractRunner = new ExtractStepRunner();
        $setRunner = new SetStepRunner();
        $assertRunner = new AssertStepRunner($evaluator);
        $delayRunner = new DelayStepRunner();

        $anyFailed = false;
        $aborted = false;

        foreach ($chain->steps as $index => $step) {
            $policy = $this->resolvePolicy($step);
            $attempt = 1;
            $stepOk = false;
            $finalOutput = [];

            while (true) {
                $reporter?->event('step.started', [
                    'index' => $index,
                    'step_name' => $step->name,
                    'step_type' => $step->type,
                    'attempt' => $attempt,
                ]);

                try {
                    if ($step->isRequest()) {
                        [$outcome, $newLastResponse] = $this->runRequestStep(
                            $step,
                            $index,
                            $attempt,
                            $context,
                            $session,
                            $secrets,
                            $envId,
                            $executor,
                            $reporter,
                        );
                        if ($newLastResponse !== null) {
                            $context->lastResponse = $newLastResponse;
                        }
                    } else {
                        $outcome = match (true) {
                            $step->isExtract() => $extractRunner->run($step, $context),
                            $step->isSet() => $setRunner->run($step, $context),
                            $step->isAssert() => $assertRunner->run($step, $context),
                            $step->isDelay() => $delayRunner->run($step, $context),
                            default => StepOutcome::failure("unknown step type '{$step->type}'"),
                        };
                    }
                } catch (Throwable $e) {
                    // Don't let an unexpected throw nuke the whole run;
                    // surface as a step failure so on_fail can decide.
                    $outcome = StepOutcome::failure(
                        'exception: ' . $e->getMessage()
                    );
                }

                $isFinalAttempt = $outcome->ok || ! $policy->shouldRetry($attempt);

                $reporter?->event('step.finished', [
                    'index' => $index,
                    'step_name' => $step->name,
                    'step_type' => $step->type,
                    'attempt' => $attempt,
                    'final' => $isFinalAttempt,
                    'ok' => $outcome->ok,
                    'reason' => $outcome->reason,
                ]);

                if ($outcome->ok) {
                    $stepOk = true;
                    $finalOutput = $outcome->output;
                    break;
                }

                $finalOutput = $outcome->output;

                if ($policy->shouldRetry($attempt)) {
                    $backoff = $policy->nextBackoffMs($attempt);
                    if ($backoff > 0) {
                        usleep($backoff * 1000);
                    }
                    $attempt++;
                    continue;
                }

                break;
            }

            // Append a stable output entry per step index so later `set $ref`
            // lookups can reach prior step outputs (Task 3 contract).
            $context->stepOutputs[$index] = $finalOutput;

            if (! $stepOk) {
                $anyFailed = true;

                if ($policy->shouldContinueOnFinalFailure()) {
                    // 'continue' — keep walking the chain.
                    continue;
                }

                // 'stop' (or retry exhausted) — abort the rest of the chain.
                $aborted = true;
                break;
            }
        }

        $session->status = $anyFailed ? 'failed' : 'passed';
        $session->ended_at = now();
        $session->summary_json = [
            'chain_id' => $chain->id,
            'chain_name' => $chain->name,
            'total' => $session->total,
            'passed' => $session->passed,
            'failed' => $session->failed,
            'skipped' => $session->skipped,
            'status' => $session->status,
            'aborted_early' => $aborted,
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
     * Execute one `request` step. Mirrors the per-request flow inside
     * `CollectionRunner::run` — resolve variables, build the executor
     * payload, persist a `Run` row, fire `request.*` reporter events,
     * and translate the executor's result into a `StepOutcome`.
     *
     * @param  array<int, string>  $secrets
     * @return array{0: StepOutcome, 1: ?ResultDto}
     */
    private function runRequestStep(
        ChainStep $step,
        int $index,
        int $attempt,
        StepContext $context,
        RunSession $session,
        array $secrets,
        ?string $envId,
        RequestExecutor $executor,
        ?ReporterInterface $reporter,
    ): array {
        $requestId = $step->requestId();
        if ($requestId === null || $requestId === '') {
            return [StepOutcome::failure('request: missing request_id'), null];
        }

        $found = $this->findRequest($requestId);
        if ($found === null) {
            return [StepOutcome::failure("request: no registered request with id '{$requestId}'"), null];
        }
        [$request, $collectionId] = $found;

        // Bridge ChainVariableScope (flat string map) into the rich shape
        // VariableSubstitutor expects. Tag the source as 'chain' so
        // downstream consumers can see at a glance that the value came
        // from chain-local scope rather than env config or overrides.
        $vars = [];
        foreach ($context->scope->snapshot() as $name => $value) {
            $vars[$name] = [
                'value' => $value,
                'is_secret' => false,
                'source' => 'chain',
            ];
        }

        $reporter?->event('request.started', [
            'index' => $index,
            'iteration' => 0,
            'attempt' => $attempt,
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
            $session->total++;
            $session->failed++;
            $session->save();
            $reporter?->event('request.finished', [
                'index' => $index,
                'iteration' => 0,
                'attempt' => $attempt,
                'request_id' => $request->id,
                'request_name' => $request->name,
                'ok' => false,
                'error_kind' => 'unresolved_variable',
                'error_message' => 'Missing: ' . implode(', ', $e->missing),
            ]);

            return [
                StepOutcome::failure('unresolved variable(s): ' . implode(', ', $e->missing)),
                null,
            ];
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
                'collection_id' => $collectionId,
                'request_id' => $request->id,
                'request_name' => $request->name,
                'environment_id' => $envId,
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
        }
        $session->save();

        $reporter?->event('request.finished', [
            'index' => $index,
            'iteration' => 0,
            'attempt' => $attempt,
            'request_id' => $request->id,
            'request_name' => $request->name,
            'run_id' => $run->id,
            'ok' => $ok,
            'response_status' => $result->status,
            'timing_ms' => $result->timingMs,
            'error_kind' => $result->errorKind,
            'evaluation' => $result->evaluation?->toArray(),
        ]);

        // Stash the optional capture_response_as label on the step output
        // so downstream `$ref` lookups can find the response status / body
        // without re-reading the run row.
        $output = [
            'response_status' => $result->status,
            'response_body' => $result->body,
            'ok' => $ok,
            'run_id' => $run->id,
        ];
        $captureAs = $step->captureResponseAs();
        if ($captureAs !== null) {
            $output['captured_as'] = $captureAs;
        }

        if ($ok) {
            return [StepOutcome::success($output), $result];
        }

        $reason = $result->errorKind !== null
            ? "request error: {$result->errorKind}"
            : 'assertions failed';

        return [
            new StepOutcome(ok: false, reason: $reason, output: $output),
            // Even on failure, surface the response so an `assert` step
            // after a `request` with `on_fail: continue` can still
            // evaluate against what came back.
            $result,
        ];
    }

    /**
     * Locate a registered request by its Postman id. Scans every
     * registered collection in order and returns the first match plus
     * the owning collection id, or null when nothing matches.
     *
     * @return array{0: RequestDto, 1: string}|null
     */
    private function findRequest(string $requestId): ?array
    {
        foreach ($this->registry->all() as $entry) {
            if ($entry['missing']) {
                continue;
            }
            try {
                $collection = $this->loader->load($entry['path']);
            } catch (Throwable) {
                continue;
            }
            $hit = $this->searchRequests($collection->items, $requestId);
            if ($hit !== null) {
                return [$hit, (string) $entry['id']];
            }
        }

        return null;
    }

    /**
     * @param  array<int, Folder|RequestDto>  $items
     */
    private function searchRequests(array $items, string $requestId): ?RequestDto
    {
        foreach ($items as $node) {
            if ($node instanceof RequestDto) {
                if ($node->id === $requestId) {
                    return $node;
                }
            } elseif ($node instanceof Folder) {
                $deeper = $this->searchRequests($node->items, $requestId);
                if ($deeper !== null) {
                    return $deeper;
                }
            }
        }

        return null;
    }

    private function resolvePolicy(ChainStep $step): FailurePolicy
    {
        $raw = $step->onFail();
        if ($raw === null) {
            return new FailurePolicy(FailurePolicy::STOP);
        }

        // Step on_fail shape per schema: { policy: stop|continue|retry, max?, backoff_ms? }.
        // FailurePolicy::fromArray accepts a few shapes; normalise to its
        // `kind` form so the value-object construction stays one path.
        $policy = $raw['policy'] ?? null;
        if (! is_string($policy)) {
            return new FailurePolicy(FailurePolicy::STOP);
        }

        if ($policy === FailurePolicy::RETRY) {
            return FailurePolicy::fromArray([
                'kind' => FailurePolicy::RETRY,
                'max' => $raw['max'] ?? 2,
                'backoff_ms' => $raw['backoff_ms'] ?? 0,
            ]);
        }

        return FailurePolicy::fromArray(['kind' => $policy]);
    }

    private function isOk(ResultDto $result): bool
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
     * @param  array<string, mixed>|null  $auth
     * @param  array<string, array{value:string,is_secret:bool,source:string}>  $vars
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

    private function oauthCache(): OAuth2TokenCache
    {
        return new OAuth2TokenCache(storage_path('postman-clone/oauth-tokens.json'));
    }
}
