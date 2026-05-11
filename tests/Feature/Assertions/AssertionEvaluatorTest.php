<?php

use HazemHammad\PostmanClone\Services\Assertions\AssertionDefinition;
use HazemHammad\PostmanClone\Services\Assertions\AssertionEvaluator;
use HazemHammad\PostmanClone\Services\Execution\ResultDto;

it('passes a status==200 assertion when response is 200', function (): void {
    $result = new ResultDto(200, [], '{}', false, 2, 5, null, null);
    $eval = new AssertionEvaluator();

    $r = $eval->evaluate($result, [
        AssertionDefinition::fromArray(['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 200]),
    ]);

    expect($r->passed())->toBeTrue();
    expect($r->outcomes[0]->ok)->toBeTrue();
    expect($r->outcomes[0]->actual)->toBe(200);
});

it('fails a status==200 assertion when response is 500', function (): void {
    $result = new ResultDto(500, [], 'oops', false, 4, 8, null, null);
    $eval = new AssertionEvaluator();

    $r = $eval->evaluate($result, [
        AssertionDefinition::fromArray(['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 200]),
    ]);

    expect($r->passed())->toBeFalse();
    expect($r->outcomes[0]->ok)->toBeFalse();
    expect($r->outcomes[0]->actual)->toBe(500);
    expect($r->outcomes[0]->reason)->toContain('expected 200');
});

it('returns empty.passed=true when no assertions are provided', function (): void {
    $result = new ResultDto(200, [], '', false, 0, 1, null, null);
    $eval = new AssertionEvaluator();

    $r = $eval->evaluate($result, []);
    expect($r->passed())->toBeTrue();
    expect($r->outcomes)->toBe([]);
});
