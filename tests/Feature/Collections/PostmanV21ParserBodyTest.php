<?php

use HazemHammad\PostmanClone\Services\Collections\Dto\Request;
use HazemHammad\PostmanClone\Services\Collections\PostmanV21Parser;

/**
 * Round-trip coverage for v0.2.7 body shapes through PostmanV21Parser.
 *
 * Postman v2.1 spells multipart as `formdata` and binary as `file`, but
 * the executor (`RequestExecutor::assembleBody`) and the SPA editor use
 * `form-data` / `binary`. The parser must translate both the mode name
 * and the row shape (Postman's file rows use `src`, executor wants
 * `value`) so that a stock Postman collection executes correctly through
 * this package without manual edits.
 */
function buildPostmanCollection(array $body): string
{
    return json_encode([
        'info' => [
            '_postman_id' => 'body-test',
            'name' => 'Body Modes',
            'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        ],
        'item' => [[
            '_postman_id' => 'r-1',
            'name' => 'Submit',
            'request' => [
                'method' => 'POST',
                'url' => 'https://api.example.com/submit',
                'body' => $body,
            ],
        ]],
    ], JSON_THROW_ON_ERROR);
}

function parseSingleRequest(string $json): Request
{
    $parsed = (new PostmanV21Parser())->parse($json);
    expect($parsed->items[0])->toBeInstanceOf(Request::class);
    /** @var Request $req */
    $req = $parsed->items[0];
    return $req;
}

it('round-trips raw bodies into a string', function () {
    $req = parseSingleRequest(buildPostmanCollection([
        'mode' => 'raw',
        'raw' => '{"x":1}',
        'options' => ['raw' => ['language' => 'json']],
    ]));

    expect($req->bodyMode)->toBe('raw');
    expect($req->body)->toBe('{"x":1}');
});

it('round-trips urlencoded bodies into key/value rows', function () {
    $req = parseSingleRequest(buildPostmanCollection([
        'mode' => 'urlencoded',
        'urlencoded' => [
            ['key' => 'name', 'value' => 'alice'],
            ['key' => 'opt', 'value' => 'on', 'disabled' => true],
        ],
    ]));

    expect($req->bodyMode)->toBe('urlencoded');
    expect($req->body)->toBe([
        ['key' => 'name', 'value' => 'alice', 'disabled' => false],
        ['key' => 'opt', 'value' => 'on', 'disabled' => true],
    ]);
});

it('translates Postman formdata mode to executor form-data and rewrites file src to value', function () {
    $req = parseSingleRequest(buildPostmanCollection([
        'mode' => 'formdata',
        'formdata' => [
            ['key' => 'name', 'value' => 'a', 'type' => 'text'],
            ['key' => 'avatar', 'src' => '/p.png', 'type' => 'file'],
        ],
    ]));

    expect($req->bodyMode)->toBe('form-data');
    expect($req->body)->toBe([
        ['key' => 'name', 'value' => 'a', 'type' => 'text', 'disabled' => false],
        ['key' => 'avatar', 'value' => '/p.png', 'type' => 'file', 'disabled' => false],
    ]);
});

it('translates Postman file mode to executor binary using file.src as the path', function () {
    $req = parseSingleRequest(buildPostmanCollection([
        'mode' => 'file',
        'file' => ['src' => '/x.bin'],
    ]));

    expect($req->bodyMode)->toBe('binary');
    expect($req->body)->toBe('/x.bin');
});

it('defaults missing formdata type to text', function () {
    $req = parseSingleRequest(buildPostmanCollection([
        'mode' => 'formdata',
        'formdata' => [
            ['key' => 'plain', 'value' => 'v'],
        ],
    ]));

    expect($req->bodyMode)->toBe('form-data');
    expect($req->body)->toBe([
        ['key' => 'plain', 'value' => 'v', 'type' => 'text', 'disabled' => false],
    ]);
});
