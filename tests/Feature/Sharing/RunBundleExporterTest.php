<?php

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Sharing\RunBundleExporter;
use HazemHammad\PostmanClone\Support\Storage;

afterEach(function () {
    // The round-trip test exercises the importer, which writes real files.
    // Wipe them so a sibling unit test's registry count isn't perturbed.
    @unlink(Storage::dir() . '/imported.json');
    $dir = Storage::importedDir();
    if (is_dir($dir)) {
        foreach (glob($dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
});

/**
 * v0.5.4 — `RunBundleExporter` produces the JSON envelope documented in
 * `docs/specs/2026-05-11-run-bundle-schema.md`. We exercise each load-
 * bearing branch separately so a regression in any one of them surfaces
 * as an isolated red test:
 *
 *  - top-level envelope is well-formed (versioned, dated, exporter id)
 *  - secrets in the env block are redacted (heuristic from EnvironmentResolver)
 *  - response bodies >5 MB get clipped + the metadata flag
 *  - the slice contains only the run's request, never the whole collection
 *
 * The Task 7 importer ↔ exporter round-trip lives in this file too, but
 * is skipped until the importer ships (TODO marker in the test).
 */

it('produces a valid bundle envelope with versioned schema and timestamps', function () {
    $run = Run::create([
        'method' => 'GET',
        'url_raw' => 'https://api.example.com/ping',
        'url_resolved' => 'https://api.example.com/ping',
        'request_payload_json' => ['headers' => [], 'params' => []],
        'response_status' => 200,
        'response_body' => 'pong',
        'response_body_truncated' => false,
    ]);

    $bundle = json_decode((new RunBundleExporter())->export($run), true);

    expect($bundle)->toBeArray()
        ->toHaveKeys(['bundle_version', 'exported_at', 'exporter', 'collection_slice', 'run']);
    expect($bundle['bundle_version'])->toBe(1);
    expect($bundle['exporter'])->toStartWith('postman-clone/');
    expect($bundle['exported_at'])->toMatch('/^\\d{4}-\\d{2}-\\d{2}T/');
    expect($bundle['run']['id'])->toBe($run->id);
    expect($bundle['run']['method'])->toBe('GET');
    expect($bundle['run']['response_body'])->toBe('pong');
    expect($bundle['run']['bundle_metadata']['body_truncated_at_export'])->toBeFalse();
});

it('redacts secret env variables (is_secret rows blanked to <redacted>)', function () {
    // The EnvironmentResolver heuristic considers a value "secret" when it
    // matches an env var whose key contains a sensitive keyword. We stage
    // that exact situation by setting $_ENV directly + a config env that
    // pulls the same literal value through.
    $_ENV['MY_API_TOKEN'] = 'super-secret-value';
    $_ENV['MY_PUBLIC_HOST'] = 'api.example.com';
    config()->set('postman-clone.environments.staging', [
        'host' => 'api.example.com',          // not secret (no sensitive key match)
        'token' => 'super-secret-value',      // secret (matches MY_API_TOKEN)
    ]);

    $run = Run::create([
        'method' => 'GET',
        'url_raw' => '{{host}}/me',
        'url_resolved' => 'https://api.example.com/me',
        'environment_id' => 'staging',
        'request_payload_json' => [],
        'response_body_truncated' => false,
    ]);

    $bundle = json_decode((new RunBundleExporter())->export($run), true);

    expect($bundle)->toHaveKey('environment');
    expect($bundle['environment']['id'])->toBe('staging');

    $byName = collect($bundle['environment']['variables'])->keyBy('name')->all();
    expect($byName['host']['value'])->toBe('api.example.com');
    expect($byName['host']['is_secret'])->toBeFalse();
    expect($byName['token']['value'])->toBe('<redacted>');
    expect($byName['token']['is_secret'])->toBeTrue();

    // And of course the literal secret never appears anywhere in the bundle.
    expect(json_encode($bundle))->not->toContain('super-secret-value');

    unset($_ENV['MY_API_TOKEN'], $_ENV['MY_PUBLIC_HOST']);
});

it('truncates response bodies above 5 MB and sets the metadata flag', function () {
    // 5 MB + 17 bytes so we can detect both the cut and the tail being gone.
    $huge = str_repeat('A', RunBundleExporter::BODY_BYTE_CAP) . 'TAIL-SHOULD-VANISH';
    $run = Run::create([
        'method' => 'GET',
        'url_raw' => 'https://x',
        'url_resolved' => 'https://x',
        'request_payload_json' => [],
        'response_body' => $huge,
        'response_body_truncated' => false,
    ]);

    $bundle = json_decode((new RunBundleExporter())->export($run), true);

    expect(strlen($bundle['run']['response_body']))->toBe(RunBundleExporter::BODY_BYTE_CAP);
    expect($bundle['run']['response_body'])->not->toContain('TAIL-SHOULD-VANISH');
    expect($bundle['run']['bundle_metadata']['body_truncated_at_export'])->toBeTrue();
    // The runner-side truncation flag is independent and stays as captured.
    expect($bundle['run']['response_body_truncated'])->toBeFalse();
});

it('includes only the run\'s request in the collection slice, not the whole collection', function () {
    $fixture = __DIR__ . '/../../Fixtures/sample-collection.postman_collection.json';
    config()->set('postman-clone.collections', [$fixture]);
    $collectionId = 'cfg:' . sha1($fixture);

    $run = Run::create([
        'method' => 'GET',
        'url_raw' => '{{base_url}}/items',
        'url_resolved' => 'https://api.example.com/items?limit=10',
        'request_payload_json' => ['headers' => [], 'params' => []],
        'collection_id' => $collectionId,
        'request_id' => 'req-1',
        'request_name' => 'List items',
        'response_body_truncated' => false,
    ]);

    $bundle = json_decode((new RunBundleExporter())->export($run), true);

    expect($bundle['collection_slice']['name'])->toBe('Sample API');
    expect($bundle['collection_slice']['requests'])->toHaveCount(1);
    expect($bundle['collection_slice']['requests'][0]['name'])->toBe('List items');
    expect($bundle['collection_slice']['requests'][0]['request']['method'])->toBe('GET');
    // Sibling request 'Create item' must NOT leak into the slice.
    $sliceJson = json_encode($bundle['collection_slice']);
    expect($sliceJson)->not->toContain('Create item');
});

it('falls back to a synthetic request DTO for ad-hoc runs without a collection', function () {
    $run = Run::create([
        'method' => 'POST',
        'url_raw' => 'https://api.example.com/orders',
        'url_resolved' => 'https://api.example.com/orders',
        'request_name' => 'Place order',
        'request_payload_json' => [
            'headers' => [['key' => 'Content-Type', 'value' => 'application/json']],
            'params' => [],
            'body_mode' => 'raw',
            'body' => '{"id":1}',
        ],
        'response_body_truncated' => false,
    ]);

    $bundle = json_decode((new RunBundleExporter())->export($run), true);

    expect($bundle['collection_slice']['name'])->toBe('Ad-hoc');
    expect($bundle['collection_slice']['requests'])->toHaveCount(1);
    $item = $bundle['collection_slice']['requests'][0];
    expect($item['name'])->toBe('Place order');
    expect($item['request']['method'])->toBe('POST');
    expect($item['request']['body']['mode'])->toBe('raw');
    expect($item['request']['body']['raw'])->toBe('{"id":1}');
});

it('omits the environment block entirely when the run has no environment_id', function () {
    $run = Run::create([
        'method' => 'GET',
        'url_raw' => 'https://x',
        'url_resolved' => 'https://x',
        'request_payload_json' => [],
        'response_body_truncated' => false,
    ]);

    $bundle = json_decode((new RunBundleExporter())->export($run), true);

    expect($bundle)->not->toHaveKey('environment');
});

/**
 * Round-trip with Task 7's `RunBundleImporter`: export a Run, import the
 * resulting JSON, and confirm the imported Run preserves the load-bearing
 * fields the user cares about — method, url, response, assertions, and
 * the `is_imported` flag that marks the synthetic record as read-only.
 */
it('round-trips through the Task 7 importer', function () {
    $fixture = __DIR__ . '/../../Fixtures/sample-collection.postman_collection.json';
    config()->set('postman-clone.collections', [$fixture]);
    $collectionId = 'cfg:' . sha1($fixture);

    $run = \HazemHammad\PostmanClone\Models\Run::create([
        'method' => 'GET',
        'url_raw' => '{{base_url}}/items',
        'url_resolved' => 'https://api.example.com/items?limit=10',
        'collection_id' => $collectionId,
        'request_id' => 'req-1',
        'request_name' => 'List items',
        'request_payload_json' => [
            'headers' => [['key' => 'Accept', 'value' => 'application/json']],
            'params' => [['key' => 'limit', 'value' => '10']],
        ],
        'response_status' => 200,
        'response_body' => 'pong',
        'response_body_truncated' => false,
    ]);

    $bundleJson = (new RunBundleExporter())->export($run);
    $imported = (new \HazemHammad\PostmanClone\Services\Sharing\RunBundleImporter())->import($bundleJson);

    $newRun = \HazemHammad\PostmanClone\Models\Run::find($imported['run_id']);
    expect($newRun)->not->toBeNull();
    expect($newRun->method)->toBe('GET');
    expect($newRun->url_raw)->toBe('{{base_url}}/items');
    expect($newRun->response_status)->toBe(200);
    expect($newRun->response_body)->toBe('pong');
    expect($newRun->is_imported)->toBeTrue();
});
