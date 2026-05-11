<?php

use HazemHammad\PostmanClone\Services\Collections\Dto\Request as RequestDto;
use HazemHammad\PostmanClone\Services\Collections\PostmanV21Parser;
use HazemHammad\PostmanClone\Services\Sharing\PostmanFragmentExporter;

/**
 * v0.5.7 — write side of Postman v2.1, scoped to a single request.
 *
 * The contract: any Request DTO the parser produces must survive a round
 * trip through `PostmanFragmentExporter::export()` and `PostmanV21Parser::parse()`
 * with identical method / url / headers / params / bodyMode / body / auth /
 * assertions. We exercise each body mode + each auth scheme separately so
 * a regression in any one of them surfaces as an isolated red test.
 */

/**
 * Wrap a single exported item in a minimal v2.1 collection envelope, run
 * it through the parser, and return the first item as a `RequestDto`.
 * Centralised so each test reads as "build → export → round-trip → expect".
 */
function exportAndReparse(RequestDto $request): RequestDto
{
    $fragmentJson = (new PostmanFragmentExporter())->export($request);
    $decoded = json_decode($fragmentJson, true);

    $wrapped = json_encode([
        'info' => [
            'name' => 'Round-trip',
            'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        ],
        'item' => [$decoded],
    ]);

    $parsed = (new PostmanV21Parser())->parse($wrapped);
    expect($parsed->items[0])->toBeInstanceOf(RequestDto::class);
    /** @var RequestDto $reparsed */
    $reparsed = $parsed->items[0];
    return $reparsed;
}

it('exports a single request as v2.1 JSON with the expected envelope', function (): void {
    $request = new RequestDto(
        id: 'r-1',
        name: 'Login',
        method: 'POST',
        url: 'https://api.example.com/auth/login',
        headers: [['key' => 'Authorization', 'value' => 'Bearer {{token}}', 'disabled' => false]],
        params: [['key' => 'lang', 'value' => 'en', 'disabled' => false]],
        bodyMode: 'raw',
        body: '{"u":"a"}',
        auth: null,
    );

    $json = (new PostmanFragmentExporter())->export($request);
    $decoded = json_decode($json, true);

    expect($decoded)->toHaveKeys(['name', 'request']);
    expect($decoded['name'])->toBe('Login');
    expect($decoded['request'])->toHaveKeys(['method', 'header', 'url', 'body']);
    expect($decoded['request']['method'])->toBe('POST');
    expect($decoded['request']['url']['raw'])->toBe('https://api.example.com/auth/login');
    expect($decoded['request']['url']['host'])->toBe(['api', 'example', 'com']);
    expect($decoded['request']['url']['path'])->toBe(['auth', 'login']);
    expect($decoded['request']['url']['query'])->toBe([['key' => 'lang', 'value' => 'en']]);
    expect($decoded['request']['body']['mode'])->toBe('raw');
    expect($decoded['request']['body']['raw'])->toBe('{"u":"a"}');
    expect($decoded['request']['body']['options']['raw']['language'])->toBe('json');
});

it('round-trips a raw body with bearer auth and headers/params cleanly', function (): void {
    $original = new RequestDto(
        id: 'r-1',
        name: 'Create item',
        method: 'POST',
        url: 'https://api.example.com/items',
        headers: [
            ['key' => 'X-Trace', 'value' => 'abc', 'disabled' => false],
            ['key' => 'X-Disabled', 'value' => 'z', 'disabled' => true],
        ],
        params: [['key' => 'q', 'value' => 'hello', 'disabled' => false]],
        bodyMode: 'raw',
        body: '{"a":1}',
        auth: ['type' => 'bearer', 'token' => 'sk-test'],
    );

    $reparsed = exportAndReparse($original);

    expect($reparsed->method)->toBe('POST');
    expect($reparsed->url)->toBe('https://api.example.com/items');
    expect($reparsed->headers)->toBe([
        ['key' => 'X-Trace', 'value' => 'abc', 'disabled' => false],
        ['key' => 'X-Disabled', 'value' => 'z', 'disabled' => true],
    ]);
    expect($reparsed->params)->toBe([
        ['key' => 'q', 'value' => 'hello', 'disabled' => false],
    ]);
    expect($reparsed->bodyMode)->toBe('raw');
    expect($reparsed->body)->toBe('{"a":1}');
    expect($reparsed->auth)->toBe(['type' => 'bearer', 'token' => 'sk-test']);
});

it('round-trips urlencoded bodies', function (): void {
    $original = new RequestDto(
        id: 'r-1',
        name: 'Submit',
        method: 'POST',
        url: 'https://api.example.com/submit',
        headers: [],
        params: [],
        bodyMode: 'urlencoded',
        body: [
            ['key' => 'name', 'value' => 'alice', 'disabled' => false],
            ['key' => 'opt', 'value' => 'on', 'disabled' => true],
        ],
        auth: null,
    );

    $reparsed = exportAndReparse($original);

    expect($reparsed->bodyMode)->toBe('urlencoded');
    expect($reparsed->body)->toBe([
        ['key' => 'name', 'value' => 'alice', 'disabled' => false],
        ['key' => 'opt', 'value' => 'on', 'disabled' => true],
    ]);
});

it('round-trips form-data bodies and rewrites file rows to src/type=file', function (): void {
    $original = new RequestDto(
        id: 'r-1',
        name: 'Upload',
        method: 'POST',
        url: 'https://api.example.com/upload',
        headers: [],
        params: [],
        bodyMode: 'form-data',
        body: [
            ['key' => 'name', 'value' => 'a', 'type' => 'text', 'disabled' => false],
            ['key' => 'avatar', 'value' => '/p.png', 'type' => 'file', 'disabled' => false],
        ],
        auth: null,
    );

    $exported = (new PostmanFragmentExporter())->export($original);
    $decoded = json_decode($exported, true);

    // Hyphen-to-no-hyphen translation: executor uses `form-data`, Postman uses `formdata`.
    expect($decoded['request']['body']['mode'])->toBe('formdata');
    // File rows MUST carry `src`, not `value` — that's the convention the
    // parser reads back from. Verify both shapes are emitted correctly.
    expect($decoded['request']['body']['formdata'][1])->toMatchArray([
        'key' => 'avatar',
        'src' => '/p.png',
        'type' => 'file',
    ]);

    $reparsed = exportAndReparse($original);
    expect($reparsed->bodyMode)->toBe('form-data');
    expect($reparsed->body)->toBe([
        ['key' => 'name', 'value' => 'a', 'type' => 'text', 'disabled' => false],
        ['key' => 'avatar', 'value' => '/p.png', 'type' => 'file', 'disabled' => false],
    ]);
});

it('round-trips binary bodies as Postman file-mode with src path', function (): void {
    $original = new RequestDto(
        id: 'r-1',
        name: 'Binary upload',
        method: 'POST',
        url: 'https://api.example.com/binary',
        headers: [],
        params: [],
        bodyMode: 'binary',
        body: '/tmp/x.bin',
        auth: null,
    );

    $exported = (new PostmanFragmentExporter())->export($original);
    $decoded = json_decode($exported, true);
    expect($decoded['request']['body']['mode'])->toBe('file');
    expect($decoded['request']['body']['file']['src'])->toBe('/tmp/x.bin');

    $reparsed = exportAndReparse($original);
    expect($reparsed->bodyMode)->toBe('binary');
    expect($reparsed->body)->toBe('/tmp/x.bin');
});

it('round-trips every auth scheme the parser understands', function (): void {
    $schemes = [
        ['type' => 'basic', 'username' => 'u', 'password' => 'p'],
        ['type' => 'api_key', 'in' => 'query', 'key' => 'X-Api', 'value' => 'k'],
        ['type' => 'api_key', 'in' => 'header', 'key' => 'X-Api', 'value' => 'k'],
        [
            'type' => 'oauth2_client_credentials',
            'token_url' => 'https://t.test/token',
            'client_id' => 'cid',
            'client_secret' => 'sec',
            'scope' => 'read',
        ],
    ];

    foreach ($schemes as $auth) {
        $original = new RequestDto(
            id: 'r-1',
            name: 'Auth',
            method: 'GET',
            url: 'https://x.test',
            headers: [],
            params: [],
            bodyMode: null,
            body: null,
            auth: $auth,
        );

        $reparsed = exportAndReparse($original);
        expect($reparsed->auth)->toBe($auth);
    }
});

it('writes assertions to both the native postman_clone slot and the event shim', function (): void {
    $original = new RequestDto(
        id: 'r-1',
        name: 'With assertions',
        method: 'GET',
        url: 'https://x.test',
        headers: [],
        params: [],
        bodyMode: null,
        body: null,
        auth: null,
        assertions: [
            ['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 200],
        ],
    );

    $exported = (new PostmanFragmentExporter())->export($original);
    $decoded = json_decode($exported, true);

    // Native shape is canonical — the parser prefers it on read.
    expect($decoded['postman_clone']['assertions'])->toBe([
        ['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 200],
    ]);

    // Shim is the survival vehicle for Postman.app round-trips. The
    // assertion JSON lives in a commented `// {...}` line so Postman's
    // exporter preserves it verbatim.
    expect($decoded['event'][0]['listen'])->toBe('test');
    $execLines = $decoded['event'][0]['script']['exec'];
    expect($execLines[0])->toBe('// postman-clone:v2.1-shim');
    expect($execLines[1])->toStartWith('// {');
    $shim = json_decode(substr($execLines[1], 3), true);
    expect($shim['assertions'][0]['expected'])->toBe(200);

    // And the parser reads them back (via the native slot, since it's present).
    $reparsed = exportAndReparse($original);
    expect($reparsed->assertions)->toBe([
        ['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 200],
    ]);
});

it('omits body and auth keys when none are present', function (): void {
    $request = new RequestDto(
        id: 'r-1',
        name: 'Plain GET',
        method: 'GET',
        url: 'https://x.test/ping',
        headers: [],
        params: [],
        bodyMode: null,
        body: null,
        auth: null,
    );

    $decoded = json_decode((new PostmanFragmentExporter())->export($request), true);
    expect($decoded['request'])->not->toHaveKey('body');
    expect($decoded['request'])->not->toHaveKey('auth');
    expect($decoded)->not->toHaveKey('postman_clone');
    expect($decoded)->not->toHaveKey('event');
});

it('exports a fragment via POST /api/requests/postman-fragment from an ad-hoc draft', function (): void {
    $res = $this->postJson('/postman/api/requests/postman-fragment', [
        'method' => 'POST',
        'url' => 'https://api.example.com/items',
        'request_name' => 'Create item',
        'headers' => [['key' => 'X-Trace', 'value' => 'abc']],
        'params' => [['key' => 'q', 'value' => 'hello']],
        'body_mode' => 'raw',
        'body' => '{"a":1}',
        'auth' => ['type' => 'bearer', 'token' => 'sk-test'],
    ]);

    $res->assertStatus(200);
    $fragment = $res->json('fragment');
    expect($fragment)->toBeString();

    $decoded = json_decode($fragment, true);
    expect($decoded['name'])->toBe('Create item');
    expect($decoded['request']['method'])->toBe('POST');
    expect($decoded['request']['auth']['type'])->toBe('bearer');
});

it('422s on an invalid fragment draft payload', function (): void {
    $res = $this->postJson('/postman/api/requests/postman-fragment', [
        'method' => 'NOTAMETHOD',
        'url' => '',
    ]);
    $res->assertStatus(422);
});
