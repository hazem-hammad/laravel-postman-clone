<?php

use HazemHammad\PostmanClone\Services\Sharing\CurlRenderer;

it('renders a multi-line curl with method, URL, headers, body, and masks secrets', function (): void {
    $rendered = (new CurlRenderer())->renderFromArray(
        method: 'POST',
        url: 'https://api.example.com/orders',
        headers: [['key' => 'Authorization', 'value' => 'Bearer secret']],
        params: [],
        bodyMode: 'raw',
        body: '{"x":1}',
        auth: null,
        secrets: ['secret'],
        includeSecrets: false,
    );

    expect($rendered)
        ->toContain('curl -X POST')
        ->toContain("'https://api.example.com/orders'")
        ->toContain('Authorization: Bearer ••••••')
        ->toContain("--data '{\"x\":1}'")
        // Multi-line continuation makes the output readable when pasted.
        ->toContain(" \\\n")
        ->not->toContain('Bearer secret');
});

it('includes secret values verbatim when includeSecrets is true', function (): void {
    $rendered = (new CurlRenderer())->renderFromArray(
        method: 'GET',
        url: 'https://x.test/items',
        headers: [['key' => 'X-Api', 'value' => 'sk-abc']],
        params: [],
        bodyMode: null,
        body: null,
        auth: null,
        secrets: ['sk-abc'],
        includeSecrets: true,
    );

    expect($rendered)
        ->toContain('sk-abc')
        ->not->toContain('••••••');
});

it('renders form-data with text and file rows using -F flags', function (): void {
    $rendered = (new CurlRenderer())->renderFromArray(
        method: 'POST',
        url: 'https://api.example.com/upload',
        headers: [],
        params: [],
        bodyMode: 'form-data',
        body: [
            ['key' => 'name', 'value' => 'avatar', 'type' => 'text'],
            ['key' => 'file', 'value' => '/tmp/a.png', 'type' => 'file'],
        ],
        auth: null,
    );

    expect($rendered)
        ->toContain("-F 'name=avatar'")
        ->toContain("-F 'file=@/tmp/a.png'");
});

it('emits basic auth via -u and bearer auth via Authorization header', function (): void {
    $basic = (new CurlRenderer())->renderFromArray(
        method: 'GET', url: 'https://x',
        auth: ['type' => 'basic', 'username' => 'alice', 'password' => 'pw'],
    );
    expect($basic)->toContain("-u 'alice:pw'");

    $bearer = (new CurlRenderer())->renderFromArray(
        method: 'GET', url: 'https://x',
        auth: ['type' => 'bearer', 'token' => 'tok'],
    );
    expect($bearer)->toContain("Authorization: Bearer tok");
});

it('emits a comment for oauth2_client_credentials instead of a runtime fetch', function (): void {
    $rendered = (new CurlRenderer())->renderFromArray(
        method: 'GET', url: 'https://x',
        auth: [
            'type' => 'oauth2_client_credentials',
            'token_url' => 'https://auth.example.com/token',
            'client_id' => 'cid',
        ],
    );
    expect($rendered)
        ->toContain('# oauth2_client_credentials')
        ->toContain('https://auth.example.com/token');
});

it('appends query params to the URL with proper urlencoding', function (): void {
    $rendered = (new CurlRenderer())->renderFromArray(
        method: 'GET',
        url: 'https://api.example.com/search',
        headers: [],
        params: [
            ['key' => 'q', 'value' => 'hello world'],
            ['key' => 'page', 'value' => '2'],
        ],
    );
    expect($rendered)->toContain('https://api.example.com/search?q=hello%20world&page=2');
});

it('shell-quotes embedded single quotes safely', function (): void {
    $rendered = (new CurlRenderer())->renderFromArray(
        method: 'POST',
        url: "https://x/it's",
        headers: [],
        params: [],
        bodyMode: 'raw',
        body: "it's a body",
    );
    // close-escape-reopen idiom: ' \' '
    expect($rendered)->toContain("it'\\''s");
});
