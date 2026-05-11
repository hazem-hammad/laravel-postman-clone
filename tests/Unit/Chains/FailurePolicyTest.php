<?php

use HazemHammad\PostmanClone\Services\Chains\FailurePolicy;

it('defaults to stop when on_fail is absent', function (): void {
    $policy = FailurePolicy::fromArray(null);

    expect($policy->kind)->toBe(FailurePolicy::STOP);
    expect($policy->maxAttempts)->toBe(1);
    expect($policy->backoffMs)->toBe(0);
    expect($policy->shouldContinueOnFinalFailure())->toBeFalse();
    expect($policy->shouldRetry(1))->toBeFalse();
});

it('parses the string shorthand "continue"', function (): void {
    $policy = FailurePolicy::fromArray('continue');

    expect($policy->kind)->toBe(FailurePolicy::CONTINUE);
    expect($policy->maxAttempts)->toBe(1);
    expect($policy->shouldContinueOnFinalFailure())->toBeTrue();
});

it('parses retry with explicit max and backoff_ms', function (): void {
    $policy = FailurePolicy::fromArray([
        'retry' => ['max' => 3, 'backoff_ms' => 500],
    ]);

    expect($policy->kind)->toBe(FailurePolicy::RETRY);
    expect($policy->maxAttempts)->toBe(3);
    expect($policy->backoffMs)->toBe(500);
});

it('reports shouldRetry while attempts remain and stops at the cap', function (): void {
    $policy = FailurePolicy::fromArray([
        'retry' => ['max' => 3, 'backoff_ms' => 500],
    ]);

    expect($policy->shouldRetry(1))->toBeTrue();
    expect($policy->shouldRetry(2))->toBeTrue();
    expect($policy->shouldRetry(3))->toBeFalse();
    expect($policy->shouldRetry(4))->toBeFalse();
});

it('computes exponential backoff doubling per attempt', function (): void {
    $policy = FailurePolicy::fromArray([
        'retry' => ['max' => 5, 'backoff_ms' => 500],
    ]);

    expect($policy->nextBackoffMs(1))->toBe(500);
    expect($policy->nextBackoffMs(2))->toBe(1000);
    expect($policy->nextBackoffMs(3))->toBe(2000);
});

it('reports shouldContinueOnFinalFailure only for the continue policy', function (): void {
    expect(FailurePolicy::fromArray('continue')->shouldContinueOnFinalFailure())->toBeTrue();
    expect(FailurePolicy::fromArray('stop')->shouldContinueOnFinalFailure())->toBeFalse();
    expect(FailurePolicy::fromArray(['retry' => ['max' => 3, 'backoff_ms' => 500]])->shouldContinueOnFinalFailure())->toBeFalse();
});

it('throws when given an unknown kind', function (): void {
    FailurePolicy::fromArray(['kind' => 'explode']);
})->throws(InvalidArgumentException::class);
