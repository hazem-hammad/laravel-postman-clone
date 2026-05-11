<?php

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Support\Storage;
use Illuminate\Http\UploadedFile;

afterEach(function () {
    // The importer writes real files; clean them so a sibling test's
    // `CollectionRegistry::all()` count doesn't include them.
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
 * v0.5.5 — `POST /api/bundles/import` endpoint. The controller is a thin
 * wrapper around `RunBundleImporter` (covered exhaustively in
 * `RunBundleImporterTest`), so this file focuses on the HTTP envelope:
 * status codes, response shape, missing file handling.
 */

it('returns 200 with collection_id + request_ids + run_id on a valid upload', function () {
    $bundle = json_encode(validBundle());
    $file = UploadedFile::fake()->createWithContent('bundle.json', $bundle);

    $res = $this->postJson('/postman/api/bundles/import', ['bundle' => $file]);

    $res->assertStatus(200);
    $payload = $res->json();
    expect($payload['collection_id'])->toStartWith('imp:');
    expect($payload['request_ids'])->toHaveCount(1);
    expect($payload['run_id'])->toBeInt();

    $run = Run::find($payload['run_id']);
    expect($run->is_imported)->toBeTrue();
});

it('returns 422 when the bundle is malformed JSON', function () {
    $file = UploadedFile::fake()->createWithContent('bundle.json', '{not json');
    $res = $this->postJson('/postman/api/bundles/import', ['bundle' => $file]);
    $res->assertStatus(422);
});

it('returns 422 when the bundle_version is unsupported', function () {
    $bundle = validBundle();
    $bundle['bundle_version'] = 99;
    $file = UploadedFile::fake()->createWithContent('bundle.json', json_encode($bundle));

    $res = $this->postJson('/postman/api/bundles/import', ['bundle' => $file]);
    $res->assertStatus(422);
});

it('returns 422 when the `bundle` field is missing entirely', function () {
    $res = $this->postJson('/postman/api/bundles/import', []);
    $res->assertStatus(422);
});

it('surfaces the bundle env block in the response for informational display', function () {
    $bundle = validBundle();
    $bundle['environment'] = [
        'id' => 'staging',
        'variables' => [
            ['name' => 'host', 'value' => 'api.example.com', 'is_secret' => false],
            ['name' => 'token', 'value' => '<redacted>', 'is_secret' => true],
        ],
    ];
    $file = UploadedFile::fake()->createWithContent('bundle.json', json_encode($bundle));

    $res = $this->postJson('/postman/api/bundles/import', ['bundle' => $file]);
    $res->assertStatus(200);
    $env = $res->json('env');
    expect($env['id'])->toBe('staging');
    expect($env['variables'])->toHaveCount(2);
});

/** @return array<string, mixed> */
function validBundle(): array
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
                        'header' => [],
                        'url' => ['raw' => 'https://api.example.com/login'],
                    ],
                ],
            ],
        ],
        'run' => [
            'method' => 'POST',
            'url_raw' => 'https://api.example.com/login',
            'url_resolved' => 'https://api.example.com/login',
            'request_payload_json' => [],
            'response_body_truncated' => false,
        ],
    ];
}
