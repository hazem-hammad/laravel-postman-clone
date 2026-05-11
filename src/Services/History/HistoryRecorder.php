<?php

namespace HazemHammad\PostmanClone\Services\History;

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Execution\ResultDto;
use HazemHammad\PostmanClone\Services\Storage\DatabaseStorage;
use HazemHammad\PostmanClone\Services\Storage\StorageInterface;
use HazemHammad\PostmanClone\Support\SecretMasker;

class HistoryRecorder
{
    private readonly StorageInterface $storage;

    private int $writes = 0;

    public function __construct(?StorageInterface $storage = null, private readonly int $pruneEvery = 50)
    {
        // Falling back to a fresh `DatabaseStorage` keeps the historical
        // zero-arg constructor (`new HistoryRecorder()`) working for tests
        // that pre-date the StorageInterface refactor.
        $this->storage = $storage ?? new DatabaseStorage();
    }

    /**
     * @param array<string, mixed> $rawPayload
     * @param array<int, string> $secrets
     */
    public function record(array $rawPayload, array $secrets, ResultDto $result): Run
    {
        $payloadForStorage = SecretMasker::maskArray([
            'headers' => $rawPayload['headers'] ?? [],
            'params' => $rawPayload['params'] ?? [],
            'body_mode' => $rawPayload['body_mode'] ?? null,
            'body' => $rawPayload['body'] ?? null,
            'auth' => $rawPayload['auth'] ?? null,
        ], $secrets);

        $urlResolved = SecretMasker::mask((string) ($rawPayload['url_resolved'] ?? ''), $secrets);

        // Pull assertion outcomes + variable extractions off the result's
        // evaluation (if any). Persisting them on the run lets the history
        // viewer surface pass/fail badges retroactively and gives Phase 2
        // a foundation for chaining extracted values into later requests.
        $evaluationArray = $result->evaluation?->toArray();
        $assertionsJson = is_array($evaluationArray['outcomes'] ?? null)
            ? $evaluationArray['outcomes']
            : null;
        // Extracted values come straight from the response body — if a JSON
        // field happens to be token-shaped, it must be redacted before we
        // persist it, same as headers/body/params.
        $extractedJson = is_array($evaluationArray['extracted'] ?? null) && $evaluationArray['extracted'] !== []
            ? SecretMasker::maskArray($evaluationArray['extracted'], $secrets)
            : null;

        $id = $this->storage->writeRun([
            // v0.4.1 — when CollectionRunner is the caller it ties each Run
            // back to its parent RunSession via `run_session_id`; for the
            // single-request `POST /api/runs` path this is just null.
            'run_session_id' => $rawPayload['run_session_id'] ?? null,
            'collection_id' => $rawPayload['collection_id'] ?? null,
            'request_id' => $rawPayload['request_id'] ?? null,
            'request_name' => $rawPayload['request_name'] ?? null,
            'environment_id' => $rawPayload['environment_id'] ?? null,
            'method' => (string) ($rawPayload['method'] ?? 'GET'),
            'url_raw' => (string) ($rawPayload['url_raw'] ?? ''),
            'url_resolved' => $urlResolved,
            'request_payload_json' => $payloadForStorage,
            'response_status' => $result->status,
            'response_headers_json' => $result->headers,
            'response_body' => $result->body,
            'response_body_path' => $result->bodyFilePath,
            'response_body_truncated' => $result->bodyTruncated,
            'response_size_bytes' => $result->sizeBytes,
            'timing_ms' => $result->timingMs,
            'error_kind' => $result->errorKind,
            'error_message' => $result->errorMessage,
            'assertions_json' => $assertionsJson,
            'extracted_json' => $extractedJson,
        ]);

        $this->writes++;
        if ($id % $this->pruneEvery === 0) {
            $this->storage->prune(
                (int) config('postman-clone.history.retain_max_rows', 5000),
                (int) config('postman-clone.history.retain_days', 14),
            );
        }

        // The recorder still hands back a `Run` model — callers (e.g. the
        // request-runner controller) read the id off it. With `MemoryStorage`
        // the row is never persisted, so we hydrate a non-existing instance
        // off the same data; only `id` is read off this return value.
        $run = new Run();
        $run->id = $id;
        $run->exists = $this->storage instanceof DatabaseStorage;
        return $this->storage instanceof DatabaseStorage
            ? (Run::find($id) ?? $run)
            : $run;
    }
}
