<?php

use HazemHammad\PostmanClone\Services\Assertions\AssertionDefinition;
use HazemHammad\PostmanClone\Services\Assertions\AssertionEvaluator;
use HazemHammad\PostmanClone\Services\Execution\ResultDto;

it('extracts a JSONPath value into the result.extracted map', function (): void {
    $body = json_encode(['data' => ['id' => 42]]);
    $result = new ResultDto(200, [], $body, false, strlen($body), 5, null, null);

    $r = (new AssertionEvaluator())->evaluate(
        $result,
        [
            AssertionDefinition::fromArray([
                'id' => 'x1',
                'matcher' => 'extract',
                'operator' => 'noop',
                'expected' => null,
                'target_meta' => ['path' => '$.data.id', 'as' => 'order_id'],
            ]),
        ],
        $body,
    );

    expect($r->extracted)->toBe(['order_id' => 42]);
    // an extract row is always ok (it doesn't fail the run on a miss; it just doesn't extract).
    expect($r->outcomes[0]->ok)->toBeTrue();
});

it('marks extract as not-ok when the path misses and the row is required', function (): void {
    $body = json_encode(['data' => []]);
    $result = new ResultDto(200, [], $body, false, strlen($body), 5, null, null);

    $r = (new AssertionEvaluator())->evaluate(
        $result,
        [
            AssertionDefinition::fromArray([
                'id' => 'x1',
                'matcher' => 'extract',
                'operator' => 'required',
                'expected' => null,
                'target_meta' => ['path' => '$.data.id', 'as' => 'order_id'],
            ]),
        ],
        $body,
    );

    expect($r->extracted)->toBe([]);
    expect($r->outcomes[0]->ok)->toBeFalse();
});
