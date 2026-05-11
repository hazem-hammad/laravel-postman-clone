<?php

it('POST /api/assertions/from-sample returns schema + default matchers (strict)', function (): void {
    $response = $this->postJson('/postman/api/assertions/from-sample', [
        'response_body' => json_encode(['email' => 'a@b.c', 'age' => 30]),
        'response_status' => 200,
        'timing_ms' => 50,
        'strictness' => 'strict',
    ]);

    $response->assertOk();
    $response->assertJsonPath('schema.type', 'object');
    $response->assertJsonPath('schema.properties.email.type', 'string');
    $response->assertJsonPath('schema.properties.age.type', 'integer');
    $response->assertJsonPath('matchers.0.matcher', 'status');
    $response->assertJsonPath('matchers.0.expected', 200);
    $response->assertJsonPath('matchers.1.matcher', 'response_time_ms');
});

it('POST /api/assertions/from-sample defaults strictness to strict when omitted', function (): void {
    $response = $this->postJson('/postman/api/assertions/from-sample', [
        'response_body' => json_encode(['x' => 'y']),
        'response_status' => 200,
    ]);

    $response->assertOk();
    // strict => bare type string (not [string, null] union).
    $response->assertJsonPath('schema.properties.x.type', 'string');
});

it('POST /api/assertions/from-sample emits nullable union types for loose', function (): void {
    $response = $this->postJson('/postman/api/assertions/from-sample', [
        'response_body' => json_encode(['x' => 'y']),
        'response_status' => 200,
        'timing_ms' => 10,
        'strictness' => 'loose',
    ]);

    $response->assertOk();
    $response->assertJsonPath('schema.required', []);
    $response->assertJsonPath('schema.properties.x.type', ['string', 'null']);
});

it('POST /api/assertions/from-sample 422s on missing response_body', function (): void {
    $response = $this->postJson('/postman/api/assertions/from-sample', [
        'response_status' => 200,
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['response_body']);
});

it('POST /api/assertions/from-sample 422s on missing response_status', function (): void {
    $response = $this->postJson('/postman/api/assertions/from-sample', [
        'response_body' => '{}',
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['response_status']);
});

it('POST /api/assertions/from-sample 422s on invalid strictness value', function (): void {
    $response = $this->postJson('/postman/api/assertions/from-sample', [
        'response_body' => '{}',
        'response_status' => 200,
        'strictness' => 'extreme',
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['strictness']);
});
