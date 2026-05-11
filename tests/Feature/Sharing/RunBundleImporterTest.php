<?php

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Collections\CollectionLoader;
use HazemHammad\PostmanClone\Services\Collections\CollectionRegistry;
use HazemHammad\PostmanClone\Services\Sharing\RunBundleExporter;
use HazemHammad\PostmanClone\Services\Sharing\RunBundleImporter;
use HazemHammad\PostmanClone\Support\Storage;

/**
 * v0.5.5 — `RunBundleImporter` accepts the JSON envelope produced by
 * `RunBundleExporter` and persists it as a new collection on disk plus a
 * synthetic `Run` row flagged `is_imported`. Bundles with wrong schema
 * version or malformed JSON throw a typed exception that the controller
 * translates into a 422.
 */

beforeEach(function () {
    // The importer writes real files under `storage/postman-clone/`. We
    // wipe both the index and the imported subtree before *and* after each
    // test so a stale entry never leaks into a sibling test's
    // `CollectionRegistry::all()` count.
    cleanImportedStorage();
});

afterEach(function () {
    cleanImportedStorage();
});

function cleanImportedStorage(): void
{
    $base = Storage::dir();
    @unlink($base . '/imported.json');
    $importedDir = Storage::importedDir();
    if (is_dir($importedDir)) {
        foreach (glob($importedDir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($importedDir);
    }
}

it('imports a minimal valid bundle and stores a Run flagged is_imported', function () {
    $bundle = baseBundle();
    $result = (new RunBundleImporter())->import(json_encode($bundle));

    expect($result['collection_id'])->toStartWith('imp:');
    expect($result['request_ids'])->toHaveCount(1);
    expect($result['run_id'])->toBeGreaterThan(0);

    $run = Run::find($result['run_id']);
    expect($run)->not->toBeNull();
    expect($run->is_imported)->toBeTrue();
    expect($run->method)->toBe('POST');
    expect($run->url_raw)->toBe('{{host}}/login');
    expect($run->collection_id)->toBe($result['collection_id']);
    expect($run->request_id)->toBe($result['request_ids'][0]);
});

it('rejects an unsupported bundle_version with a RuntimeException', function () {
    $bundle = baseBundle();
    $bundle['bundle_version'] = 99;
    (new RunBundleImporter())->import(json_encode($bundle));
})->throws(\RuntimeException::class, 'Unsupported bundle_version');

it('rejects malformed JSON with InvalidArgumentException', function () {
    (new RunBundleImporter())->import('{not valid');
})->throws(\InvalidArgumentException::class, 'not valid JSON');

it('rejects missing top-level keys', function () {
    (new RunBundleImporter())->import(json_encode(['bundle_version' => 1, 'collection_slice' => []]));
})->throws(\InvalidArgumentException::class);

it('rejects an empty collection_slice.requests array', function () {
    $bundle = baseBundle();
    $bundle['collection_slice']['requests'] = [];
    (new RunBundleImporter())->import(json_encode($bundle));
})->throws(\InvalidArgumentException::class, 'non-empty array');

it('writes a parseable collection file on disk under the imported/ dir', function () {
    $bundle = baseBundle();
    $result = (new RunBundleImporter())->import(json_encode($bundle));

    $rawId = substr($result['collection_id'], strlen('imp:'));
    $path = Storage::importedDir() . '/' . $rawId . '.postman_collection.json';
    expect(is_file($path))->toBeTrue();

    // The on-disk file is a fully valid v2.1 collection — the loader is
    // strict, so this is a real round-trip assertion.
    $collection = (new CollectionLoader())->load($path);
    expect($collection->items)->toHaveCount(1);
});

it('nests the slice under a folder named after the original slice when a target is given', function () {
    config()->set('postman-clone.collections', []);
    $bundle = baseBundle();
    $bundle['collection_slice']['name'] = 'BugRepro';

    $result = (new RunBundleImporter())->import(json_encode($bundle), 'some-target-id');

    $rawId = substr($result['collection_id'], strlen('imp:'));
    $path = Storage::importedDir() . '/' . $rawId . '.postman_collection.json';
    $doc = json_decode(file_get_contents($path), true);
    // Single top-level item, a folder, whose name is the original slice name.
    expect($doc['item'])->toHaveCount(1);
    expect($doc['item'][0]['name'])->toBe('BugRepro');
    expect($doc['item'][0]['item'])->toBeArray();
    expect($doc['item'][0]['item'])->toHaveCount(1);
});

it('round-trips with the Task 6 exporter: import preserves method/url/headers/body/assertions', function () {
    // Seed a Run with a fixture-backed collection so the exporter has a
    // real collection slice to draw from.
    $fixture = __DIR__ . '/../../Fixtures/sample-collection.postman_collection.json';
    config()->set('postman-clone.collections', [$fixture]);
    $collectionId = 'cfg:' . sha1($fixture);

    $sourceRun = Run::create([
        'method' => 'POST',
        'url_raw' => '{{base_url}}/items',
        'url_resolved' => 'https://api.example.com/items',
        'collection_id' => $collectionId,
        'request_id' => 'req-2',
        'request_name' => 'Create item',
        'request_payload_json' => [
            'headers' => [['key' => 'Content-Type', 'value' => 'application/json']],
            'params' => [],
            'body_mode' => 'raw',
            'body' => '{"name":"hello"}',
        ],
        'response_status' => 201,
        'response_headers_json' => ['content-type' => ['application/json']],
        'response_body' => '{"ok":true}',
        'response_body_truncated' => false,
        'response_size_bytes' => 11,
        'timing_ms' => 87,
        'assertions_json' => [
            ['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 201, 'actual' => 201, 'ok' => true, 'reason' => null],
        ],
        'extracted_json' => ['name' => 'hello'],
    ]);

    $bundleJson = (new RunBundleExporter())->export($sourceRun);
    $imported = (new RunBundleImporter())->import($bundleJson);

    $newRun = Run::find($imported['run_id']);
    expect($newRun->method)->toBe('POST');
    expect($newRun->url_raw)->toBe('{{base_url}}/items');
    expect($newRun->response_status)->toBe(201);
    expect($newRun->response_body)->toBe('{"ok":true}');
    expect($newRun->assertions_json)->toBe([
        ['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 201, 'actual' => 201, 'ok' => true, 'reason' => null],
    ]);
    expect($newRun->extracted_json)->toBe(['name' => 'hello']);
    expect($newRun->is_imported)->toBeTrue();

    // The new collection lives in the registry too, so the SPA's
    // bootstrap will pick it up on next refresh.
    $entry = (new CollectionRegistry())->find($imported['collection_id']);
    expect($entry)->not->toBeNull();
    expect($entry['source'])->toBe('imported');
});

it('returns the environment block from the bundle for informational display', function () {
    $bundle = baseBundle();
    $bundle['environment'] = [
        'id' => 'staging',
        'variables' => [
            ['name' => 'host', 'value' => 'api.example.com', 'is_secret' => false],
            ['name' => 'token', 'value' => '<redacted>', 'is_secret' => true],
        ],
    ];

    $importer = new RunBundleImporter();
    $env = $importer->environment(json_encode($bundle));
    expect($env)->not->toBeNull();
    expect($env['id'])->toBe('staging');
    expect($env['variables'])->toHaveCount(2);
});

/**
 * @return array<string, mixed>
 */
function baseBundle(): array
{
    return [
        'bundle_version' => 1,
        'exported_at' => '2026-05-11T18:30:00Z',
        'exporter' => 'postman-clone/0.5.0-dev',
        'collection_slice' => [
            'name' => 'Imported',
            'requests' => [
                [
                    'name' => 'Login',
                    'request' => [
                        'method' => 'POST',
                        'header' => [['key' => 'Content-Type', 'value' => 'application/json']],
                        'url' => ['raw' => '{{host}}/login'],
                        'body' => [
                            'mode' => 'raw',
                            'raw' => '{"u":"a"}',
                            'options' => ['raw' => ['language' => 'json']],
                        ],
                    ],
                ],
            ],
        ],
        'run' => [
            'id' => 99,
            'method' => 'POST',
            'url_raw' => '{{host}}/login',
            'url_resolved' => 'https://api.example.com/login',
            'response_status' => 200,
            'response_headers_json' => ['content-type' => ['application/json']],
            'response_body' => '{"ok":true}',
            'response_body_truncated' => false,
            'response_size_bytes' => 11,
            'timing_ms' => 142,
            'request_payload_json' => [
                'headers' => [['key' => 'Content-Type', 'value' => 'application/json']],
                'params' => [],
                'body_mode' => 'raw',
                'body' => '{"u":"a"}',
            ],
            'request_name' => 'Login',
            'created_at' => '2026-05-11T10:00:00Z',
            'bundle_metadata' => ['body_truncated_at_export' => false],
        ],
    ];
}
