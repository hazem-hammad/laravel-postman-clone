<?php

it('POST /api/assertions/evaluate returns passing outcomes against the supplied response snapshot', function (): void {
    $response = $this->postJson('/postman/api/assertions/evaluate', [
        'response_status' => 200,
        'response_headers' => ['Content-Type' => ['application/json']],
        'response_body' => json_encode(['email' => 'a@b.c', 'age' => 30]),
        'timing_ms' => 42,
        'assertions' => [
            ['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 200],
            ['id' => 'a2', 'matcher' => 'response_time_ms', 'operator' => 'in_range', 'expected' => [0, 500]],
            [
                'id' => 'a3',
                'matcher' => 'body.json',
                'operator' => 'equals',
                'expected' => 'a@b.c',
                'target_meta' => ['path' => '$.email'],
            ],
        ],
    ]);

    $response->assertOk();
    $response->assertJsonPath('evaluation.passed', true);
    $response->assertJsonPath('evaluation.outcomes.0.matcher', 'status');
    $response->assertJsonPath('evaluation.outcomes.0.ok', true);
    $response->assertJsonPath('evaluation.outcomes.1.ok', true);
    $response->assertJsonPath('evaluation.outcomes.2.ok', true);
    $response->assertJsonPath('evaluation.outcomes.2.actual', 'a@b.c');
});

it('POST /api/assertions/evaluate marks mismatched rows as failed without touching history', function (): void {
    $response = $this->postJson('/postman/api/assertions/evaluate', [
        'response_status' => 404,
        'response_body' => json_encode(['error' => 'not found']),
        'timing_ms' => 12,
        'assertions' => [
            ['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 200],
        ],
    ]);

    $response->assertOk();
    $response->assertJsonPath('evaluation.passed', false);
    $response->assertJsonPath('evaluation.outcomes.0.ok', false);
    $response->assertJsonPath('evaluation.outcomes.0.actual', 404);
});

it('POST /api/assertions/evaluate 422s when response_status or assertions are missing', function (): void {
    $response = $this->postJson('/postman/api/assertions/evaluate', []);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['response_status', 'assertions']);
});
