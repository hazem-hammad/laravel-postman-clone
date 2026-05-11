<?php

namespace HazemHammad\PostmanClone\Services\Sharing;

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Collections\CollectionLoader;
use HazemHammad\PostmanClone\Services\Collections\CollectionRegistry;
use HazemHammad\PostmanClone\Services\Collections\Dto\Folder;
use HazemHammad\PostmanClone\Services\Collections\Dto\Request as RequestDto;
use HazemHammad\PostmanClone\Services\Environments\EnvironmentResolver;
use HazemHammad\PostmanClone\Services\Github\IssueBodyComposer;

/**
 * v0.5.4 — serialise a single stored `Run` to a self-contained JSON bundle
 * a teammate can re-run on a different machine.
 *
 * The bundle is a tight three-part envelope:
 *   - `collection_slice` — just the one request the run executed, in the
 *     same Postman v2.1 shape that `PostmanFragmentExporter` (v0.5.7) emits,
 *     so importers can append it to any existing collection by reusing the
 *     parser.
 *   - `environment` — the variables resolved at run time, with secret
 *     values replaced by the literal `"<redacted>"` marker. Detection
 *     reuses `EnvironmentResolver::resolve()`'s `is_secret` flag — same
 *     heuristic the masker applies elsewhere.
 *   - `run` — the captured Run record itself. Response bodies above 5 MB
 *     are truncated at export with a `bundle_metadata.body_truncated_at_export`
 *     flag, so consumers can tell "this was clipped to fit a bundle" apart
 *     from "the runner clipped this when capturing it" (which lives on the
 *     existing `response_body_truncated` column).
 *
 * The full schema lives in `docs/specs/2026-05-11-run-bundle-schema.md`.
 */
class RunBundleExporter
{
    /** Response body hard cap (5 MB), enforced at export time. */
    public const BODY_BYTE_CAP = 5 * 1024 * 1024;

    public function __construct(
        private readonly PostmanFragmentExporter $fragmentExporter = new PostmanFragmentExporter(),
        private readonly CollectionRegistry $collections = new CollectionRegistry(),
        private readonly CollectionLoader $loader = new CollectionLoader(),
        private readonly EnvironmentResolver $environments = new EnvironmentResolver(),
    ) {}

    /**
     * Render a JSON-encoded bundle. The `$envId` override lets callers pin
     * the environment when the Run record's own `environment_id` was null
     * but they want to attach a resolved env anyway (e.g. ad-hoc runs).
     */
    public function export(Run $run, ?int $envId = null): string
    {
        unset($envId); // reserved for forward compatibility; env always comes from the run

        $bundle = [
            'bundle_version' => 1,
            'exported_at' => now()->toIso8601String(),
            'exporter' => 'postman-clone/' . IssueBodyComposer::PACKAGE_VERSION_FALLBACK,
            'collection_slice' => $this->collectionSlice($run),
            'run' => $this->runSection($run),
        ];

        $env = $this->environmentSection($run);
        if ($env !== null) {
            // Slot env between slice and run for readability — matches the
            // doc order and keeps secrets visible at a glance.
            $bundle = [
                'bundle_version' => $bundle['bundle_version'],
                'exported_at' => $bundle['exported_at'],
                'exporter' => $bundle['exporter'],
                'collection_slice' => $bundle['collection_slice'],
                'environment' => $env,
                'run' => $bundle['run'],
            ];
        }

        return (string) json_encode(
            $bundle,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT,
        );
    }

    /**
     * Build the collection slice. Two paths:
     *  - Run came from a known collection-resident request → resolve via
     *    `CollectionRegistry` + `CollectionLoader`, walk to the matching
     *    request id, hand it to `PostmanFragmentExporter`.
     *  - Ad-hoc run (or collection no longer on disk) → synthesise a
     *    Request DTO from the captured `request_payload_json`. Same
     *    fragment exporter is used, so the slice shape is identical.
     *
     * @return array<string, mixed>
     */
    protected function collectionSlice(Run $run): array
    {
        $name = 'Ad-hoc';
        $requestDto = null;

        if (is_string($run->collection_id) && $run->collection_id !== '') {
            $entry = $this->collections->find($run->collection_id);
            if ($entry !== null && empty($entry['missing'])) {
                try {
                    $collection = $this->loader->load($entry['path']);
                    $name = $collection->name;
                    if (is_string($run->request_id) && $run->request_id !== '') {
                        $requestDto = $this->findRequest($collection->items, $run->request_id);
                    }
                } catch (\Throwable) {
                    // Collection unreadable — fall through to synthetic DTO below.
                }
            }
        }

        if ($requestDto === null) {
            $requestDto = $this->syntheticRequest($run);
        }

        $fragmentJson = $this->fragmentExporter->export($requestDto);
        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode($fragmentJson, true);
        $item = is_array($decoded) ? $decoded : [];

        return [
            'name' => $name,
            'requests' => [$item],
        ];
    }

    /**
     * Synthesise a Request DTO from a Run's captured payload. This is how
     * ad-hoc runs and runs whose source collection has been deleted still
     * round-trip cleanly through the importer.
     */
    protected function syntheticRequest(Run $run): RequestDto
    {
        $payload = $run->request_payload_json;
        $headers = $this->kvRows($payload['headers'] ?? null);
        $params = $this->kvRows($payload['params'] ?? null);

        $bodyMode = $payload['body_mode'] ?? null;
        if (!is_string($bodyMode) || $bodyMode === '') {
            $bodyMode = null;
        }
        $body = $payload['body'] ?? null;

        $auth = $payload['auth'] ?? null;
        if (!is_array($auth)) {
            $auth = null;
        }

        return new RequestDto(
            id: $run->request_id ?? 'run-' . ($run->id ?? 'adhoc'),
            name: $run->request_name ?? trim($run->method . ' ' . $run->url_raw),
            method: strtoupper($run->method),
            url: $run->url_raw,
            headers: $headers,
            params: $params,
            bodyMode: $bodyMode,
            body: $body,
            auth: $auth,
        );
    }

    /**
     * @param mixed $rows
     * @return array<int, array{key:string,value:string,disabled?:bool}>
     */
    protected function kvRows(mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $r = [
                'key' => (string) ($row['key'] ?? ''),
                'value' => (string) ($row['value'] ?? ''),
            ];
            if (!empty($row['disabled'])) {
                $r['disabled'] = true;
            }
            $out[] = $r;
        }
        return $out;
    }

    /**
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

    /**
     * Resolved env vars, with `is_secret` rows blanked to `"<redacted>"`.
     * Returns null when the run had no `environment_id` so we don't emit
     * an empty `environment: {}` block.
     *
     * @return array<string, mixed>|null
     */
    protected function environmentSection(Run $run): ?array
    {
        $envId = $run->environment_id;
        if (!is_string($envId) || $envId === '') {
            return null;
        }

        $resolved = $this->environments->resolve($envId);
        $variables = [];
        foreach ($resolved as $name => $row) {
            $variables[] = [
                'name' => (string) $name,
                'value' => $row['is_secret'] ? '<redacted>' : $row['value'],
                'is_secret' => (bool) $row['is_secret'],
            ];
        }

        return [
            'id' => $envId,
            'variables' => $variables,
        ];
    }

    /**
     * The bundled `run` section: the model's captured fields plus a
     * `bundle_metadata` slot for exporter-side flags (currently just
     * `body_truncated_at_export`).
     *
     * @return array<string, mixed>
     */
    protected function runSection(Run $run): array
    {
        $body = $run->response_body;
        $truncatedAtExport = false;
        if (is_string($body) && strlen($body) > self::BODY_BYTE_CAP) {
            // substr on a byte-string is byte-safe; we deliberately don't
            // mb_substr here because the cap is about wire size, not chars.
            $body = substr($body, 0, self::BODY_BYTE_CAP);
            $truncatedAtExport = true;
        }

        return [
            'id' => $run->id,
            'method' => $run->method,
            'url_raw' => $run->url_raw,
            'url_resolved' => $run->url_resolved,
            'response_status' => $run->response_status,
            'error_kind' => $run->error_kind,
            'error_message' => $run->error_message,
            'timing_ms' => $run->timing_ms,
            'request_name' => $run->request_name,
            'collection_id' => $run->collection_id,
            'request_id' => $run->request_id,
            'environment_id' => $run->environment_id,
            'request_payload_json' => $run->request_payload_json,
            'response_headers_json' => $run->response_headers_json,
            'response_body' => $body,
            'response_body_truncated' => (bool) $run->response_body_truncated,
            'response_size_bytes' => $run->response_size_bytes,
            'assertions' => $run->assertions_json,
            'extracted' => $run->extracted_json,
            'created_at' => optional($run->created_at)->toIso8601String(),
            'bundle_metadata' => [
                'body_truncated_at_export' => $truncatedAtExport,
            ],
        ];
    }
}
