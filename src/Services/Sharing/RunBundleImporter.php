<?php

namespace HazemHammad\PostmanClone\Services\Sharing;

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Collections\CollectionLoader;
use HazemHammad\PostmanClone\Services\Collections\CollectionRegistry;
use HazemHammad\PostmanClone\Support\Storage;

/**
 * v0.5.5 — read side of the bundle envelope produced by `RunBundleExporter`.
 *
 * Imports are *additive*: we never overwrite or merge into the user's
 * existing collection JSON on disk. Two outcomes:
 *
 *  1. **No target** — materialise a brand-new collection under
 *     `storage/postman-clone/imported/<id>.postman_collection.json` and
 *     register it via `imported.json` so the `CollectionRegistry` picks
 *     it up alongside config + upload entries.
 *  2. **Target supplied** — same disk write, but the target's display name
 *     is preserved and the bundle's slice becomes a top-level folder
 *     inside the new file (single-file import, scoped name). The
 *     `targetCollectionId` is purely a *naming hint* — we do NOT
 *     surgery-edit the target's source file. This keeps imports safe
 *     against file-on-disk conflicts and makes the rollback a single
 *     unlink.
 *
 * The Run row created here carries `is_imported = true`. The permalink
 * view + the SPA's history list both honour that flag to render
 * imported runs as read-only — replays open the request as a fresh
 * editable tab rather than mutating the imported record.
 *
 * Environment variables from the bundle are *informational only*.
 * `<redacted>` values would silently break a replay, and forging values
 * into the user's local environment file would be a surprising
 * side-effect of "Import bundle". The controller surfaces them so the
 * user can recreate the env manually.
 */
class RunBundleImporter
{
    /** Current schema version this importer accepts. */
    public const SUPPORTED_BUNDLE_VERSION = 1;

    public function __construct(
        private readonly CollectionRegistry $collections = new CollectionRegistry(),
        private readonly CollectionLoader $loader = new CollectionLoader(),
    ) {}

    /**
     * Import the given JSON-encoded bundle.
     *
     * @return array{collection_id:string, request_ids:array<int,string>, run_id:int}
     *
     * @throws \InvalidArgumentException on malformed JSON or schema-shape mismatch
     * @throws \RuntimeException on a `bundle_version` we don't support
     */
    public function import(string $bundleJson, ?string $targetCollectionId = null): array
    {
        $bundle = $this->decode($bundleJson);
        $this->validate($bundle);

        /** @var array<string, mixed> $slice */
        $slice = $bundle['collection_slice'];
        /** @var array<string, mixed> $runSection */
        $runSection = $bundle['run'];

        // Pick a display name. With a target, prefix with the target's
        // display name so the user can find the imported chunk later
        // ("MyAPI ← Bundle import 2026-05-11 18:30").
        $sliceName = is_string($slice['name'] ?? null) ? (string) $slice['name'] : 'Imported';
        $displayName = $sliceName;
        if ($targetCollectionId !== null) {
            $targetEntry = $this->collections->find($targetCollectionId);
            if ($targetEntry !== null) {
                $displayName = $targetEntry['name'] . ' ← ' . $sliceName;
            }
        }

        $importId = $this->newImportId();
        $importedAt = now()->toIso8601String();

        // Build a real Postman v2.1 collection JSON file out of the slice
        // and write it to disk. Request ids are suffixed with the import
        // id so they can't collide with existing requests if the same
        // bundle is imported twice (or alongside its sibling, the
        // already-on-disk source collection).
        $rewrittenItems = $this->rewriteRequestIds($slice['requests'] ?? [], $importId);
        $requestIds = $this->collectRequestIds($rewrittenItems);

        $collectionDoc = [
            'info' => [
                '_postman_id' => $importId,
                'name' => $displayName,
                'description' => $targetCollectionId !== null
                    ? "Bundle imported under target $targetCollectionId at $importedAt"
                    : "Bundle imported at $importedAt",
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'item' => $targetCollectionId !== null
                // Nest under a folder so the slice doesn't pretend to be
                // the target's root.
                ? [[
                    'name' => $sliceName,
                    'item' => $rewrittenItems,
                ]]
                : $rewrittenItems,
        ];

        $this->writeCollection($importId, $collectionDoc, $displayName, $importedAt);

        $collectionId = 'imp:' . $importId;

        // Resolve the primary request id for the Run record. The bundle
        // schema guarantees exactly one request per slice; if multiple
        // ever show up we still take the first as the canonical anchor.
        $primaryRequestId = $requestIds[0] ?? null;

        $run = $this->createSyntheticRun(
            runSection: $runSection,
            collectionId: $collectionId,
            requestId: $primaryRequestId,
        );

        return [
            'collection_id' => $collectionId,
            'request_ids' => $requestIds,
            'run_id' => (int) $run->id,
        ];
    }

    /**
     * Surface the env block from a bundle without applying it. The
     * controller passes this straight back to the SPA so it can show
     * "import these variables manually" guidance.
     *
     * @return array<string, mixed>|null
     */
    public function environment(string $bundleJson): ?array
    {
        try {
            $bundle = $this->decode($bundleJson);
        } catch (\InvalidArgumentException) {
            return null;
        }
        $env = $bundle['environment'] ?? null;
        return is_array($env) ? $env : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function decode(string $bundleJson): array
    {
        try {
            $bundle = json_decode($bundleJson, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Bundle is not valid JSON: ' . $e->getMessage());
        }
        if (!is_array($bundle)) {
            throw new \InvalidArgumentException('Bundle must be a JSON object.');
        }
        return $bundle;
    }

    /**
     * @param array<string, mixed> $bundle
     */
    protected function validate(array $bundle): void
    {
        if (!array_key_exists('bundle_version', $bundle)) {
            throw new \InvalidArgumentException('Missing bundle_version.');
        }
        if ($bundle['bundle_version'] !== self::SUPPORTED_BUNDLE_VERSION) {
            throw new \RuntimeException(sprintf(
                'Unsupported bundle_version: got %s, expected %d.',
                var_export($bundle['bundle_version'], true),
                self::SUPPORTED_BUNDLE_VERSION,
            ));
        }
        foreach (['collection_slice', 'run'] as $key) {
            if (!isset($bundle[$key]) || !is_array($bundle[$key])) {
                throw new \InvalidArgumentException("Missing or malformed `$key` in bundle.");
            }
        }
        $slice = $bundle['collection_slice'];
        if (!isset($slice['requests']) || !is_array($slice['requests']) || count($slice['requests']) === 0) {
            throw new \InvalidArgumentException('collection_slice.requests must be a non-empty array.');
        }
    }

    /**
     * Rewrite request item ids so re-importing the same bundle doesn't
     * collide with the prior import (or with the original source
     * collection if it happens to live on disk).
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    protected function rewriteRequestIds(array $items, string $importId): array
    {
        $suffix = '-imported-' . $importId;
        $out = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = is_string($item['name'] ?? null) ? (string) $item['name'] : 'Imported';
            $sigBasis = $name . '|' . $importId;
            $existing = is_string($item['_postman_id'] ?? null) && $item['_postman_id'] !== ''
                ? (string) $item['_postman_id']
                : substr(sha1($sigBasis), 0, 16);
            $item['_postman_id'] = $existing . $suffix;
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Collect the rewritten request ids in document order. Used both as
     * the controller's response and to anchor the synthetic Run.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, string>
     */
    protected function collectRequestIds(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $id = $item['_postman_id'] ?? null;
            if (is_string($id) && $id !== '') {
                $out[] = $id;
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $doc
     */
    protected function writeCollection(string $importId, array $doc, string $displayName, string $importedAt): void
    {
        $dir = Storage::importedDir();
        if (!is_dir($dir)) {
            mkdir($dir, 0775, recursive: true);
        }

        $path = $dir . '/' . $importId . '.postman_collection.json';
        $json = (string) json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        file_put_contents($path, $json);

        // Sanity-check what we just wrote — if the parser can't read it
        // back the importer would silently leak a half-formed file.
        $this->loader->load($path);

        // Register the entry so the SPA bootstrap + collections endpoint
        // surface it on the next refresh.
        $indexPath = Storage::path('imported.json');
        $index = [];
        if (is_file($indexPath)) {
            $existing = json_decode((string) file_get_contents($indexPath), associative: true) ?: [];
            if (is_array($existing)) {
                $index = $existing;
            }
        }
        $index[] = [
            'id' => $importId,
            'original_name' => $displayName,
            'imported_at' => $importedAt,
        ];
        file_put_contents($indexPath, (string) json_encode(
            $index,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT,
        ));
    }

    /**
     * Build the synthetic `Run` record from the bundle's `run` section.
     * Fields mirror the exporter's output one-for-one.
     *
     * @param array<string, mixed> $runSection
     */
    protected function createSyntheticRun(
        array $runSection,
        string $collectionId,
        ?string $requestId,
    ): Run {
        $method = is_string($runSection['method'] ?? null) ? (string) $runSection['method'] : 'GET';
        $urlRaw = is_string($runSection['url_raw'] ?? null) ? (string) $runSection['url_raw'] : '';
        $urlResolved = is_string($runSection['url_resolved'] ?? null)
            ? (string) $runSection['url_resolved']
            : $urlRaw;

        $assertions = $runSection['assertions'] ?? null;
        if (!is_array($assertions)) {
            $assertions = null;
        }
        $extracted = $runSection['extracted'] ?? null;
        if (!is_array($extracted)) {
            $extracted = null;
        }
        $requestPayload = $runSection['request_payload_json'] ?? [];
        if (!is_array($requestPayload)) {
            $requestPayload = [];
        }
        $responseHeaders = $runSection['response_headers_json'] ?? null;
        if (!is_array($responseHeaders)) {
            $responseHeaders = null;
        }

        return Run::create([
            'method' => strtoupper($method),
            'url_raw' => $urlRaw,
            'url_resolved' => $urlResolved,
            'collection_id' => $collectionId,
            'request_id' => $requestId,
            'request_name' => $runSection['request_name'] ?? null,
            'environment_id' => $runSection['environment_id'] ?? null,
            'request_payload_json' => $requestPayload,
            'response_status' => $runSection['response_status'] ?? null,
            'response_headers_json' => $responseHeaders,
            'response_body' => $runSection['response_body'] ?? null,
            'response_body_truncated' => (bool) ($runSection['response_body_truncated'] ?? false),
            'response_size_bytes' => $runSection['response_size_bytes'] ?? null,
            'timing_ms' => $runSection['timing_ms'] ?? null,
            'error_kind' => $runSection['error_kind'] ?? null,
            'error_message' => $runSection['error_message'] ?? null,
            'assertions_json' => $assertions,
            'extracted_json' => $extracted,
            'is_imported' => true,
        ]);
    }

    protected function newImportId(): string
    {
        // 16-char hex matches the Postman parser's fallback id width — short
        // enough for filenames, long enough that two bundles imported in
        // the same second don't collide.
        return substr(sha1(uniqid('import-', more_entropy: true)), 0, 16);
    }
}
