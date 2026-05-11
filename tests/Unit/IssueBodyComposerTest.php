<?php

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Github\IssueBodyComposer;

it('builds the body with all context blocks present', function () {
    $body = (new IssueBodyComposer())->compose([
        'user_body' => 'Returns 500 on empty payload.',
        'collection_name' => 'Ticket Scape API',
        'request_path' => 'Auth / Email Start',
        'method' => 'POST',
        'url_raw' => '{{base_url}}/api/v1/auth/email/start',
        'url_resolved' => 'http://ticketscape.test/api/v1/auth/email/start',
        'env_id' => 'local',
        'branch' => 'feat/auth-flow',
        'last_run' => ['status' => 401, 'error_kind' => null, 'message' => 'Invalid or missing API key', 'timing_ms' => 37],
        'filer_login' => 'hazem-hammad',
    ]);

    expect($body)->toContain('Returns 500 on empty payload.');
    expect($body)->toContain('## Request');
    expect($body)->toContain('**Method + URL:** POST `{{base_url}}/api/v1/auth/email/start`');
    expect($body)->toContain('**Resolved URL:** http://ticketscape.test/api/v1/auth/email/start');
    expect($body)->toContain('**Active env:** `local`');
    expect($body)->toContain('**Branch:** `feat/auth-flow`');
    expect($body)->toContain('**Last response:** 401 (37 ms)');
    expect($body)->toContain('> Filed via Postman Clone by @hazem-hammad');
});

it('omits last_run block when no run was made', function () {
    $body = (new IssueBodyComposer())->compose([
        'user_body' => 'See above.', 'collection_name' => 'X', 'request_path' => 'Y',
        'method' => 'GET', 'url_raw' => 'u', 'url_resolved' => 'u', 'env_id' => null,
        'branch' => null, 'last_run' => null, 'filer_login' => 'me',
    ]);
    expect($body)->not->toContain('Last response');
    expect($body)->not->toContain('## Response');
});

/**
 * v0.5.3 — enrichment from a stored Run.
 *
 * The cases below use a Run model unsaved (no DB hit) so we can assert pure
 * markdown shape without spinning the storage connection. All Run fields we
 * touch are simple array/scalar properties via Eloquent magic.
 */

function makeRun(array $overrides = []): Run
{
    $run = new Run();
    $run->id = 42;
    $run->method = 'POST';
    $run->url_raw = '{{base_url}}/api/v1/orders';
    $run->url_resolved = 'https://api.example.com/api/v1/orders';
    $run->request_payload_json = [
        'headers' => [
            ['key' => 'Authorization', 'value' => 'Bearer sk-leakme'],
            ['key' => 'Content-Type', 'value' => 'application/json'],
        ],
        'params' => [],
        'body_mode' => 'raw',
        'body' => '{"qty":1,"token":"sk-leakme"}',
    ];
    $run->response_status = 500;
    $run->response_headers_json = [
        'Content-Type' => 'application/json',
        'X-Trace' => 'abc-123',
        'X-Echo-Auth' => 'Bearer sk-leakme',
    ];
    $run->response_body = '{"error":"boom","echo":"sk-leakme"}';
    $run->response_body_truncated = false;
    $run->response_size_bytes = 35;
    $run->timing_ms = 173;
    $run->error_kind = null;
    $run->error_message = null;

    foreach ($overrides as $k => $v) {
        $run->{$k} = $v;
    }
    return $run;
}

it('includes a masked curl block in the Reproduce section', function () {
    $body = (new IssueBodyComposer())->compose([
        'user_body' => 'Server returns 500 with masked token.',
        'collection_name' => 'Ticket Scape API',
        'request_path' => 'Orders / Create',
        'method' => 'POST',
        'url_raw' => '{{base_url}}/api/v1/orders',
        'url_resolved' => 'https://api.example.com/api/v1/orders',
        'env_id' => 'staging',
        'branch' => 'feat/orders',
        'last_run' => null,
        'filer_login' => 'qa-bot',
        'run' => makeRun(),
        'secrets' => ['sk-leakme'],
        'permalink_url' => 'https://app.test/postman/runs/42',
        'version' => '0.5.0-dev',
        'commit_sha' => 'ac3a780',
    ]);

    expect($body)->toContain('## Reproduce');
    expect($body)->toContain('```bash');
    expect($body)->toContain('curl -X POST');
    expect($body)->not->toContain('sk-leakme');
    expect($body)->toContain('••••••');
});

it('uses stable section headers so downstream scripts can grep', function () {
    $body = (new IssueBodyComposer())->compose([
        'user_body' => 'Repro bundle.',
        'collection_name' => 'C',
        'request_path' => 'R',
        'method' => 'GET',
        'url_raw' => 'https://x',
        'url_resolved' => 'https://x',
        'env_id' => 'staging',
        'branch' => 'main',
        'last_run' => null,
        'filer_login' => 'qa',
        'run' => makeRun(),
        'secrets' => [],
        'permalink_url' => 'https://app.test/postman/runs/42',
        'version' => '0.5.0-dev',
        'commit_sha' => 'deadbee',
    ]);

    expect($body)->toContain('## Request');
    expect($body)->toContain('## Response');
    expect($body)->toContain('## Environment');
    expect($body)->toContain('## Reproduce');
});

it('renders a response headers markdown table with values masked', function () {
    $body = (new IssueBodyComposer())->compose([
        'user_body' => 'x',
        'collection_name' => 'c', 'request_path' => 'r', 'method' => 'GET',
        'url_raw' => 'u', 'url_resolved' => 'u', 'env_id' => null, 'branch' => null,
        'last_run' => null, 'filer_login' => 'me',
        'run' => makeRun(),
        'secrets' => ['sk-leakme'],
    ]);

    expect($body)->toContain('| Header | Value |');
    expect($body)->toContain('| Content-Type | application/json |');
    expect($body)->toContain('X-Echo-Auth');
    expect($body)->not->toContain('Bearer sk-leakme');
});

it('puts the response body inside a collapsed <details> and masks secrets', function () {
    $body = (new IssueBodyComposer())->compose([
        'user_body' => 'x',
        'collection_name' => 'c', 'request_path' => 'r', 'method' => 'GET',
        'url_raw' => 'u', 'url_resolved' => 'u', 'env_id' => null, 'branch' => null,
        'last_run' => null, 'filer_login' => 'me',
        'run' => makeRun(),
        'secrets' => ['sk-leakme'],
    ]);

    expect($body)->toContain('<details><summary>Response body excerpt</summary>');
    expect($body)->toContain('</details>');
    expect($body)->not->toContain('"echo":"sk-leakme"');
});

it('caps body at GitHub limit by stripping the response excerpt and pointing to permalink', function () {
    // 100KB of response body — well over the 2KB excerpt cap; but the
    // excerpt itself is capped, so to actually hit the body-limit branch
    // we craft a user_body that swells past 65535 with the excerpt added.
    $huge = str_repeat('A', 100 * 1024);
    $bigUserBody = str_repeat('user comment line.\n', 4000); // ~76 KB

    $body = (new IssueBodyComposer())->compose([
        'user_body' => $bigUserBody,
        'collection_name' => 'c', 'request_path' => 'r', 'method' => 'GET',
        'url_raw' => 'u', 'url_resolved' => 'u', 'env_id' => null, 'branch' => null,
        'last_run' => null, 'filer_login' => 'me',
        'run' => makeRun(['response_body' => $huge, 'response_size_bytes' => strlen($huge)]),
        'permalink_url' => 'https://app.test/postman/runs/42',
    ]);

    expect(strlen($body))->toBeLessThanOrEqual(IssueBodyComposer::GITHUB_BODY_LIMIT);
    expect($body)->toContain('See full response at permalink: https://app.test/postman/runs/42');
});

it('truncates a 100KB response excerpt to 2KB inline', function () {
    $huge = str_repeat('B', 100 * 1024);

    $body = (new IssueBodyComposer())->compose([
        'user_body' => 'small',
        'collection_name' => 'c', 'request_path' => 'r', 'method' => 'GET',
        'url_raw' => 'u', 'url_resolved' => 'u', 'env_id' => null, 'branch' => null,
        'last_run' => null, 'filer_login' => 'me',
        'run' => makeRun(['response_body' => $huge, 'response_size_bytes' => strlen($huge)]),
    ]);

    // 2KB cap on excerpt — body stays well under the GitHub limit.
    expect(strlen($body))->toBeLessThan(10 * 1024);
    expect($body)->toContain('... (truncated at 2048 bytes)');
});

it('includes postman-clone version, branch, and commit in the Environment section', function () {
    $body = (new IssueBodyComposer())->compose([
        'user_body' => 'x',
        'collection_name' => 'c', 'request_path' => 'r', 'method' => 'GET',
        'url_raw' => 'u', 'url_resolved' => 'u',
        'env_id' => 'staging',
        'branch' => 'feat/v0.5',
        'last_run' => null, 'filer_login' => 'me',
        'version' => '0.5.0-dev',
        'commit_sha' => 'ac3a780',
    ]);

    expect($body)->toContain('## Environment');
    expect($body)->toContain('**Active env:** `staging`');
    expect($body)->toContain('**Branch:** `feat/v0.5`');
    expect($body)->toContain('**Commit:** `ac3a780`');
    expect($body)->toContain('**postman-clone:** `0.5.0-dev`');
});

it('renders a permalink-only Reproduce section when no Run is attached', function () {
    $body = (new IssueBodyComposer())->compose([
        'user_body' => 'x',
        'collection_name' => 'c', 'request_path' => 'r', 'method' => 'GET',
        'url_raw' => 'u', 'url_resolved' => 'u', 'env_id' => null, 'branch' => null,
        'last_run' => null, 'filer_login' => 'me',
        'permalink_url' => 'https://app.test/postman/runs/99',
    ]);

    expect($body)->toContain('## Reproduce');
    expect($body)->toContain('**Permalink:** https://app.test/postman/runs/99');
});
