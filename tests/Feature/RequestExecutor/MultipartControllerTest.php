<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use HazemHammad\PostmanClone\Models\Run;
use Illuminate\Http\UploadedFile;
use Psr\Http\Message\RequestInterface;

/**
 * Pre-bind a Guzzle client whose outgoing requests are captured into the
 * provided ref. The capture middleware sits on top of a MockHandler that
 * returns 200 by default — tests that need a different response can pass
 * one in.
 *
 * @param array{0: ?RequestInterface} $captureRef
 */
function bindCapturingClient(array &$captureRef, MockHandler $mock = null): void
{
    $mock = $mock ?? new MockHandler([new Response(200, [], 'ok')]);
    $handler = HandlerStack::create($mock);
    $handler->push(function (callable $next) use (&$captureRef) {
        return function (RequestInterface $request, array $options) use (&$captureRef, $next) {
            $captureRef[0] = $request;
            return $next($request, $options);
        };
    });
    app()->instance(Client::class, new Client(['handler' => $handler]));
}

it('accepts a multipart /api/runs with a form-data file row', function (): void {
    $captureRef = [null];
    bindCapturingClient($captureRef);

    $upload = UploadedFile::fake()->createWithContent('avatar.png', 'PNG-BYTES');

    $payload = [
        'method' => 'POST',
        'url' => 'https://api.example.com/upload',
        'headers' => [],
        'params' => [],
        'body_mode' => 'form-data',
        'body' => [
            ['key' => 'name', 'value' => 'alice', 'type' => 'text'],
            // The file row's `value` is a placeholder ref pointing into the
            // multipart files map by row index. The controller resolves it
            // to the uploaded file's real path before handing off to the
            // executor.
            ['key' => 'avatar', 'value' => 'file:1', 'type' => 'file'],
        ],
        'environment_id' => null,
        'collection_id' => null,
        'request_id' => null,
        'request_name' => null,
    ];

    $res = $this->call(
        'POST',
        '/postman/api/runs',
        // POST form fields
        ['payload' => json_encode($payload)],
        [], // cookies
        // Files keyed by `body.<index>` matching the placeholder `file:<index>`
        ['body' => [1 => $upload]],
        ['HTTP_ACCEPT' => 'application/json'],
    );

    $res->assertStatus(200);
    expect(Run::count())->toBe(1);

    $sent = $captureRef[0];
    expect($sent)->not->toBeNull();
    expect($sent?->getHeaderLine('Content-Type'))
        ->toStartWith('multipart/form-data; boundary=');

    $sentBody = (string) $sent?->getBody();
    expect($sentBody)->toContain('name="name"');
    expect($sentBody)->toContain('alice');
    expect($sentBody)->toContain('name="avatar"');
    expect($sentBody)->toContain('PNG-BYTES');
});

it('accepts a multipart /api/runs with a binary body', function (): void {
    $captureRef = [null];
    bindCapturingClient($captureRef);

    $upload = UploadedFile::fake()->createWithContent('blob.bin', "raw\x00bytes");

    $payload = [
        'method' => 'PUT',
        'url' => 'https://api.example.com/blob',
        'headers' => [],
        'params' => [],
        'body_mode' => 'binary',
        // For binary, `body` is a placeholder ref to the single uploaded file.
        'body' => 'file:body',
        'environment_id' => null,
        'collection_id' => null,
        'request_id' => null,
        'request_name' => null,
    ];

    $res = $this->call(
        'POST',
        '/postman/api/runs',
        ['payload' => json_encode($payload)],
        [],
        ['body' => $upload],
        ['HTTP_ACCEPT' => 'application/json'],
    );

    $res->assertStatus(200);

    $sent = $captureRef[0];
    expect($sent?->getHeaderLine('Content-Type'))->toBe('application/octet-stream');
    expect((string) $sent?->getBody())->toBe("raw\x00bytes");
});

it('still accepts JSON /api/runs (regression for the non-multipart path)', function (): void {
    $captureRef = [null];
    bindCapturingClient($captureRef, new MockHandler([new Response(200, [], '{"ok":true}')]));

    $res = $this->postJson('/postman/api/runs', [
        'method' => 'GET',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'environment_id' => null,
        'collection_id' => null,
        'request_id' => null,
        'request_name' => null,
    ]);

    $res->assertStatus(200);
    expect($res->json('result.status'))->toBe(200);
});
