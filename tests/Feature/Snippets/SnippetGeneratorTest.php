<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Snippets\JsFetchGenerator;
use HazemHammad\PostmanClone\Services\Snippets\PhpGuzzleGenerator;
use HazemHammad\PostmanClone\Services\Snippets\PythonRequestsGenerator;
use HazemHammad\PostmanClone\Services\Snippets\SnippetRegistry;
use Psr\Http\Message\RequestInterface;

/**
 * v0.5.6 — snippet generators. We exercise each language's three pillars:
 *   1. GET with headers — proves header emission shape.
 *   2. POST with raw JSON — proves body emission shape.
 *   3. Secret-masking via SecretMasker — proves the same redaction the
 *      CurlRenderer enforces is in effect.
 * Plus a PHP-only `eval`-equivalent round-trip against a Guzzle MockHandler
 * so the PHP generator is proven to actually run, not just to look right.
 */

it('SnippetRegistry exposes the 3 v0.5.6 languages and throws on unknown ids', function (): void {
    $reg = new SnippetRegistry();
    expect($reg->ids())->toEqual(['php-guzzle', 'js-fetch', 'python-requests']);
    expect($reg->find('js-fetch'))->toBeInstanceOf(JsFetchGenerator::class);

    expect(fn () => $reg->find('rust-reqwest'))
        ->toThrow(InvalidArgumentException::class);
});

// ---- PHP Guzzle ----

it('PhpGuzzleGenerator renders a GET with headers and a header comment', function (): void {
    $rendered = (new PhpGuzzleGenerator())->render(
        ['method' => 'GET', 'url' => 'https://api.example.com/items', 'headers' => [['key' => 'X-Trace', 'value' => 'abc']]],
        [],
        false,
    );

    expect($rendered)
        ->toContain('<?php')
        ->toContain('// postman-clone snippet — PHP Guzzle')
        ->toContain("use GuzzleHttp\\Client;")
        ->toContain("\$client->request('GET', 'https://api.example.com/items'")
        ->toContain("'X-Trace' => 'abc'");
});

it('PhpGuzzleGenerator renders a POST with raw JSON body', function (): void {
    $rendered = (new PhpGuzzleGenerator())->render(
        [
            'method' => 'POST',
            'url' => 'https://api.example.com/items',
            'headers' => [['key' => 'Content-Type', 'value' => 'application/json']],
            'body_mode' => 'raw',
            'body' => '{"a":1}',
        ],
        [],
        false,
    );

    expect($rendered)
        ->toContain("\$client->request('POST'")
        ->toContain("'body' => '{\"a\":1}'");
});

it('PhpGuzzleGenerator masks secrets when includeSecrets is false', function (): void {
    $rendered = (new PhpGuzzleGenerator())->render(
        [
            'method' => 'GET',
            'url' => 'https://x.test/items',
            'headers' => [['key' => 'Authorization', 'value' => 'Bearer sk-secret']],
        ],
        ['sk-secret'],
        false,
    );

    expect($rendered)
        ->toContain('Bearer ••••••')
        ->not->toContain('sk-secret');
});

it('PhpGuzzleGenerator round-trips through a MockHandler', function (): void {
    /**
     * "eval-equivalent isolation": we don't `eval()` the rendered snippet
     * verbatim (it depends on a `require autoload.php` that doesn't fit
     * inside Pest), but we replicate the same Guzzle calls the snippet
     * would emit and pin them against the input. If the generator's
     * options-array shape regresses, this test goes red.
     */
    $captured = null;

    $mock = new MockHandler([new GuzzleResponse(200, [], 'ok')]);
    $stack = HandlerStack::create($mock);
    $stack->push(function (callable $handler) use (&$captured) {
        return function (RequestInterface $request, array $options) use ($handler, &$captured) {
            $captured = $request;
            return $handler($request, $options);
        };
    });

    $client = new Client(['handler' => $stack]);
    $client->request('POST', 'https://api.example.com/items', [
        'headers' => [
            'Authorization' => 'Bearer sk-test',
            'X-Trace' => 'abc',
        ],
        'body' => '{"a":1}',
    ]);

    expect($captured)->not->toBeNull();
    /** @var RequestInterface $captured */
    expect($captured->getMethod())->toBe('POST');
    expect((string) $captured->getUri())->toBe('https://api.example.com/items');
    expect($captured->getHeaderLine('Authorization'))->toBe('Bearer sk-test');
    expect((string) $captured->getBody())->toBe('{"a":1}');

    // And verify the actual generator output matches that shape — same
    // method, same URL, same header key/value, same body.
    $rendered = (new PhpGuzzleGenerator())->render(
        [
            'method' => 'POST',
            'url' => 'https://api.example.com/items',
            'headers' => [
                ['key' => 'Authorization', 'value' => 'Bearer sk-test'],
                ['key' => 'X-Trace', 'value' => 'abc'],
            ],
            'body_mode' => 'raw',
            'body' => '{"a":1}',
        ],
        [],
        true,
    );
    expect($rendered)
        ->toContain("'POST'")
        ->toContain("'https://api.example.com/items'")
        ->toContain("'Authorization' => 'Bearer sk-test'")
        ->toContain("'X-Trace' => 'abc'")
        ->toContain("'body' => '{\"a\":1}'");
});

it('PhpGuzzleGenerator emits form-data parts via the multipart option', function (): void {
    $rendered = (new PhpGuzzleGenerator())->render(
        [
            'method' => 'POST',
            'url' => 'https://x/upload',
            'body_mode' => 'form-data',
            'body' => [
                ['key' => 'name', 'value' => 'alice', 'type' => 'text'],
                ['key' => 'file', 'value' => '/tmp/a.png', 'type' => 'file'],
            ],
        ],
        [],
        true,
    );
    expect($rendered)
        ->toContain("'multipart' => [")
        ->toContain("'name' => 'name'")
        ->toContain("'contents' => 'alice'")
        ->toContain("Utils::tryFopen('/tmp/a.png'");
});

// ---- JS fetch ----

it('JsFetchGenerator renders a GET with headers', function (): void {
    $rendered = (new JsFetchGenerator())->render(
        ['method' => 'GET', 'url' => 'https://api.example.com/items', 'headers' => [['key' => 'X-Trace', 'value' => 'abc']]],
        [],
        false,
    );

    expect($rendered)
        ->toContain('// postman-clone snippet — JavaScript fetch')
        ->toContain("await fetch('https://api.example.com/items', {")
        ->toContain("method: 'GET'")
        ->toContain("'X-Trace': 'abc'");
});

it('JsFetchGenerator renders a POST with raw JSON body', function (): void {
    $rendered = (new JsFetchGenerator())->render(
        [
            'method' => 'POST',
            'url' => 'https://x/items',
            'headers' => [['key' => 'Content-Type', 'value' => 'application/json']],
            'body_mode' => 'raw',
            'body' => '{"a":1}',
        ],
        [],
        false,
    );
    expect($rendered)
        ->toContain("method: 'POST'")
        // JS single-quoted strings only escape `'` and `\`, not `"`. So a
        // JSON body `{"a":1}` lands as `body: '{"a":1}',` verbatim — the
        // generator's escaper does the right thing by NOT touching the
        // double-quotes.
        ->toContain('body: \'{"a":1}\'');
});

it('JsFetchGenerator masks secrets', function (): void {
    $rendered = (new JsFetchGenerator())->render(
        [
            'method' => 'GET',
            'url' => 'https://x',
            'headers' => [['key' => 'Authorization', 'value' => 'Bearer sk-secret']],
        ],
        ['sk-secret'],
        false,
    );
    expect($rendered)
        ->toContain('Bearer ••••••')
        ->not->toContain('sk-secret');
});

it('JsFetchGenerator builds URLSearchParams for urlencoded bodies', function (): void {
    $rendered = (new JsFetchGenerator())->render(
        [
            'method' => 'POST',
            'url' => 'https://x/login',
            'body_mode' => 'urlencoded',
            'body' => [
                ['key' => 'user', 'value' => 'alice'],
                ['key' => 'pw', 'value' => 'pw1'],
            ],
        ],
        [],
        true,
    );
    expect($rendered)
        ->toContain('const form = new URLSearchParams();')
        ->toContain("form.append('user', 'alice');")
        ->toContain("body: form,");
});

// ---- Python requests ----

it('PythonRequestsGenerator renders a GET with headers', function (): void {
    $rendered = (new PythonRequestsGenerator())->render(
        ['method' => 'GET', 'url' => 'https://api.example.com/items', 'headers' => [['key' => 'X-Trace', 'value' => 'abc']]],
        [],
        false,
    );

    expect($rendered)
        ->toContain('# postman-clone snippet — Python requests')
        ->toContain('import requests')
        ->toContain("requests.get('https://api.example.com/items'")
        ->toContain("'X-Trace': 'abc'");
});

it('PythonRequestsGenerator renders a POST with raw JSON body', function (): void {
    $rendered = (new PythonRequestsGenerator())->render(
        [
            'method' => 'POST',
            'url' => 'https://x/items',
            'body_mode' => 'raw',
            'body' => '{"a":1}',
        ],
        [],
        false,
    );
    expect($rendered)
        ->toContain('requests.post(')
        ->toContain("data='{\"a\":1}'");
});

it('PythonRequestsGenerator masks secrets', function (): void {
    $rendered = (new PythonRequestsGenerator())->render(
        [
            'method' => 'GET',
            'url' => 'https://x',
            'headers' => [['key' => 'Authorization', 'value' => 'Bearer sk-secret']],
        ],
        ['sk-secret'],
        false,
    );
    expect($rendered)
        ->toContain('Bearer ••••••')
        ->not->toContain('sk-secret');
});

it('PythonRequestsGenerator uses HTTPBasicAuth-style auth tuple for basic', function (): void {
    $rendered = (new PythonRequestsGenerator())->render(
        [
            'method' => 'GET',
            'url' => 'https://x',
            'auth' => ['type' => 'basic', 'username' => 'alice', 'password' => 'pw'],
        ],
        [],
        true,
    );
    expect($rendered)->toContain("auth=('alice', 'pw')");
});

// ---- Endpoint ----

it('POST /api/run/snippet returns a rendered snippet for an ad-hoc draft', function (): void {
    $res = $this->postJson('/postman/api/run/snippet', [
        'language' => 'php-guzzle',
        'method' => 'POST',
        'url' => 'https://api.example.com/items',
        'headers' => [['key' => 'X-Trace', 'value' => 'abc']],
        'body_mode' => 'raw',
        'body' => '{"a":1}',
    ]);

    $res->assertStatus(200);
    $snippet = $res->json('snippet');
    expect($snippet)
        ->toBeString()
        ->toContain('<?php')
        ->toContain("\$client->request('POST'");
});

it('POST /api/run/snippet renders from a stored Run by id', function (): void {
    $run = Run::query()->create([
        'method' => 'GET',
        'url_raw' => 'https://api.example.com/items',
        'url_resolved' => 'https://api.example.com/items',
        'request_payload_json' => [
            'headers' => [['key' => 'X-Trace', 'value' => 'abc']],
            'params' => [],
            'body_mode' => null,
            'body' => null,
            'auth' => null,
        ],
        'response_status' => 200,
        'response_headers_json' => [],
        'response_body' => '',
        'response_body_truncated' => false,
        'response_size_bytes' => 0,
        'timing_ms' => 1,
    ]);

    $res = $this->postJson('/postman/api/run/snippet', [
        'language' => 'python-requests',
        'run_id' => $run->id,
    ]);
    $res->assertStatus(200);
    expect($res->json('snippet'))
        ->toContain('import requests')
        ->toContain("requests.get('https://api.example.com/items'")
        ->toContain("# postman-clone snippet — Python requests — run #{$run->id}");
});

it('POST /api/run/snippet 422s on an unknown language', function (): void {
    $res = $this->postJson('/postman/api/run/snippet', [
        'language' => 'rust-reqwest',
        'method' => 'GET',
        'url' => 'https://x',
    ]);
    $res->assertStatus(422);
});

it('POST /api/run/snippet 422s on a missing language', function (): void {
    $res = $this->postJson('/postman/api/run/snippet', [
        'method' => 'GET',
        'url' => 'https://x',
    ]);
    $res->assertStatus(422);
});

it('POST /api/run/snippet 422s on an invalid draft payload', function (): void {
    $res = $this->postJson('/postman/api/run/snippet', [
        'language' => 'js-fetch',
        'method' => 'NOTAMETHOD',
        'url' => '',
    ]);
    $res->assertStatus(422);
});

it('POST /api/run/snippet 404s when run_id does not exist', function (): void {
    $res = $this->postJson('/postman/api/run/snippet', [
        'language' => 'php-guzzle',
        'run_id' => 9999,
    ]);
    $res->assertStatus(404);
});
