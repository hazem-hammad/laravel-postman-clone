<?php

use HazemHammad\PostmanClone\Services\Assertions\AssertionEvaluator;
use HazemHammad\PostmanClone\Services\Chains\ChainStep;
use HazemHammad\PostmanClone\Services\Chains\ChainVariableScope;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\AssertStepRunner;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\StepContext;
use HazemHammad\PostmanClone\Services\Execution\ResultDto;

function assertRunnerResponse(int $status, array $headers, string $body, int $timingMs = 5): ResultDto
{
    return new ResultDto(
        status: $status,
        headers: $headers,
        body: $body,
        bodyTruncated: false,
        sizeBytes: strlen($body),
        timingMs: $timingMs,
        errorKind: null,
        errorMessage: null,
    );
}

it('returns ok when every DSL matcher passes via the kind→matcher bridge', function (): void {
    $context = new StepContext(
        scope: new ChainVariableScope([]),
        lastResponse: assertRunnerResponse(200, ['content-type' => ['application/json']], '{"id":42}'),
    );

    $step = ChainStep::fromArray([
        'type' => 'assert',
        'name' => 'check status',
        'matchers' => [
            ['kind' => 'status', 'operator' => 'equals', 'expected' => 200],
        ],
    ]);

    $outcome = (new AssertStepRunner(new AssertionEvaluator))->run($step, $context);

    expect($outcome->ok)->toBeTrue();
    expect($outcome->reason)->toBeNull();
    expect($outcome->output['outcomes'])->toBeArray()->toHaveCount(1);
    expect($outcome->output['outcomes'][0]['ok'])->toBeTrue();
    expect($outcome->output['outcomes'][0]['matcher'])->toBe('status');
});

it('returns not-ok with a failure count reason when at least one matcher fails', function (): void {
    $context = new StepContext(
        scope: new ChainVariableScope([]),
        lastResponse: assertRunnerResponse(500, ['content-type' => ['application/json']], '{"id":42}'),
    );

    $step = ChainStep::fromArray([
        'type' => 'assert',
        'name' => 'mixed pass+fail',
        'matchers' => [
            ['kind' => 'status', 'operator' => 'equals', 'expected' => 200],
            ['kind' => 'body.json', 'operator' => 'equals', 'expected' => 42, 'target_meta' => ['path' => '$.id']],
        ],
    ]);

    $outcome = (new AssertStepRunner(new AssertionEvaluator))->run($step, $context);

    expect($outcome->ok)->toBeFalse();
    expect($outcome->reason)->toBe('1 assertion(s) failed');
    expect($outcome->output['outcomes'][0]['matcher'])->toBe('status');
    expect($outcome->output['outcomes'][0]['ok'])->toBeFalse();
    expect($outcome->output['outcomes'][1]['ok'])->toBeTrue();
});

it('fails fast with a clear reason when there is no prior response', function (): void {
    $context = new StepContext(scope: new ChainVariableScope([]));

    $step = ChainStep::fromArray([
        'type' => 'assert',
        'name' => 'no response yet',
        'matchers' => [
            ['kind' => 'status', 'operator' => 'equals', 'expected' => 200],
        ],
    ]);

    $outcome = (new AssertStepRunner(new AssertionEvaluator))->run($step, $context);

    expect($outcome->ok)->toBeFalse();
    expect($outcome->reason)->toBe('no response to assert against');
    expect($outcome->output)->toBe([]);
});

it('bridges status, header, body.json, and response_time_ms matchers in one run', function (): void {
    $context = new StepContext(
        scope: new ChainVariableScope([]),
        lastResponse: assertRunnerResponse(
            status: 201,
            headers: ['Content-Type' => ['application/json'], 'X-Trace-Id' => ['abc-123']],
            body: '{"order":{"id":42,"name":"widget"}}',
            timingMs: 120,
        ),
    );

    $step = ChainStep::fromArray([
        'type' => 'assert',
        'name' => 'multi-matcher',
        'matchers' => [
            ['kind' => 'status', 'operator' => 'equals', 'expected' => 201],
            ['kind' => 'header', 'operator' => 'equals', 'expected' => 'abc-123', 'target_meta' => ['header' => 'X-Trace-Id']],
            ['kind' => 'body.json', 'operator' => 'equals', 'expected' => 42, 'target_meta' => ['path' => '$.order.id']],
            ['kind' => 'response_time_ms', 'operator' => 'in_range', 'expected' => [0, 1000]],
        ],
    ]);

    $outcome = (new AssertStepRunner(new AssertionEvaluator))->run($step, $context);

    expect($outcome->ok)->toBeTrue();
    expect($outcome->output['outcomes'])->toHaveCount(4);
    foreach ($outcome->output['outcomes'] as $row) {
        expect($row['ok'])->toBeTrue();
    }
    expect(array_column($outcome->output['outcomes'], 'matcher'))->toBe([
        'status',
        'header',
        'body.json',
        'response_time_ms',
    ]);
});
