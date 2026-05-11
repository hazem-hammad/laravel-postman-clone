<?php

use HazemHammad\PostmanClone\Models\Run;

it('returns left/right + status_diff + header_diff + body_diff', function (): void {
    $left = Run::create([
        'method' => 'GET',
        'url_raw' => '{{host}}/users/1',
        'url_resolved' => 'https://api.example.com/users/1',
        'request_id' => 'users/show',
        'request_name' => 'Show user',
        'response_status' => 200,
        'timing_ms' => 80,
        'request_payload_json' => [],
        'response_headers_json' => [
            'content-type' => ['application/json'],
            'x-trace' => ['abc'],
        ],
        'response_body' => '{"data":{"email":"a@b","age":30}}',
        'response_body_truncated' => false,
    ]);

    $right = Run::create([
        'method' => 'GET',
        'url_raw' => '{{host}}/users/1',
        'url_resolved' => 'https://api.example.com/users/1',
        'request_id' => 'users/show',
        'request_name' => 'Show user',
        'response_status' => 500,
        'timing_ms' => 240,
        'request_payload_json' => [],
        'response_headers_json' => [
            'content-type' => ['application/json'],
            'x-trace' => ['def'],
            'x-new' => ['yes'],
        ],
        'response_body' => '{"data":{"email":"a@c","age":"30"}}',
        'response_body_truncated' => false,
    ]);

    $res = $this->getJson("/postman/api/runs/diff?a={$left->id}&b={$right->id}");
    $res->assertStatus(200);

    expect($res->json('left.run_id'))->toBe($left->id);
    expect($res->json('right.run_id'))->toBe($right->id);
    expect($res->json('status_diff'))->toMatchArray(['left' => 200, 'right' => 500]);

    $headerDiff = $res->json('header_diff');
    expect($headerDiff)->toContainEqual(['key' => 'x-trace', 'kind' => 'changed', 'left' => 'abc', 'right' => 'def']);
    expect($headerDiff)->toContainEqual(['key' => 'x-new', 'kind' => 'added', 'right' => 'yes']);

    $bodyDiff = $res->json('body_diff');
    expect($bodyDiff)->toContainEqual(['path' => '/data/email', 'kind' => 'changed', 'left' => 'a@b', 'right' => 'a@c']);
    expect($bodyDiff)->toContainEqual(['path' => '/data/age', 'kind' => 'type_changed', 'left' => 30, 'right' => '30']);
});

it('returns body_diff=null when either body is not valid JSON', function (): void {
    $left = Run::create([
        'method' => 'GET', 'url_raw' => 'x', 'url_resolved' => 'x',
        'request_payload_json' => [],
        'response_status' => 200,
        'response_body' => '<html>plain</html>',
        'response_body_truncated' => false,
    ]);
    $right = Run::create([
        'method' => 'GET', 'url_raw' => 'x', 'url_resolved' => 'x',
        'request_payload_json' => [],
        'response_status' => 200,
        'response_body' => '<html>changed</html>',
        'response_body_truncated' => false,
    ]);

    $res = $this->getJson("/postman/api/runs/diff?a={$left->id}&b={$right->id}");
    $res->assertStatus(200);
    expect($res->json('body_diff'))->toBeNull();
});

it('returns 404 when either run is missing', function (): void {
    $r = Run::create([
        'method' => 'GET', 'url_raw' => 'x', 'url_resolved' => 'x',
        'request_payload_json' => [], 'response_body_truncated' => false,
    ]);

    $this->getJson("/postman/api/runs/diff?a={$r->id}&b=999999")->assertStatus(404);
    $this->getJson("/postman/api/runs/diff?a=999999&b={$r->id}")->assertStatus(404);
});

it('returns 422 when query params are missing or non-numeric', function (): void {
    $this->getJson('/postman/api/runs/diff')->assertStatus(422);
    $this->getJson('/postman/api/runs/diff?a=abc&b=def')->assertStatus(422);
});
