<?php

use HazemHammad\PostmanClone\Services\Assertions\ExpectedSampleBuilder;

it('generates a strict schema with required + types from a sample object', function (): void {
    $sample = ['email' => 'a@b.c', 'age' => 30, 'active' => true];
    $b = new ExpectedSampleBuilder();

    $result = $b->buildFromSample(
        sampleBody: json_encode($sample),
        responseStatus: 200,
        timingMs: 50,
        strictness: 'strict',
    );

    expect($result['schema']['type'])->toBe('object');
    expect($result['schema']['required'])->toContain('email');
    expect($result['schema']['required'])->toContain('age');
    expect($result['schema']['required'])->toContain('active');
    expect($result['schema']['properties']['email']['type'])->toBe('string');
    expect($result['schema']['properties']['age']['type'])->toBe('integer');
    expect($result['schema']['properties']['active']['type'])->toBe('boolean');
});

it('generates a loose schema with no required + nullable types', function (): void {
    $sample = ['email' => 'a@b.c'];
    $result = (new ExpectedSampleBuilder())->buildFromSample(
        sampleBody: json_encode($sample),
        responseStatus: 200,
        timingMs: 10,
        strictness: 'loose',
    );

    expect($result['schema']['required'] ?? [])->toBe([]);
    expect($result['schema']['properties']['email']['type'])->toBe(['string', 'null']);
});

it('generates a required-only schema: keys present but values still loose (nullable)', function (): void {
    $sample = ['email' => 'a@b.c', 'age' => 30];
    $result = (new ExpectedSampleBuilder())->buildFromSample(
        sampleBody: json_encode($sample),
        responseStatus: 200,
        timingMs: 10,
        strictness: 'required-only',
    );

    expect($result['schema']['required'])->toContain('email');
    expect($result['schema']['required'])->toContain('age');
    // required-only forces presence but not type-equality: same union-with-null as loose.
    expect($result['schema']['properties']['email']['type'])->toBe(['string', 'null']);
});

it('emits default matchers: status equals N + response_time_ms in_range [0, max(500, 5*N)]', function (): void {
    $sample = ['x' => 1];
    $result = (new ExpectedSampleBuilder())->buildFromSample(
        sampleBody: json_encode($sample),
        responseStatus: 200,
        timingMs: 100,
        strictness: 'strict',
    );

    $matchers = $result['matchers'];
    expect($matchers)->toHaveCount(2);
    expect($matchers[0]['matcher'])->toBe('status');
    expect($matchers[0]['operator'])->toBe('equals');
    expect($matchers[0]['expected'])->toBe(200);
    expect($matchers[1]['matcher'])->toBe('response_time_ms');
    expect($matchers[1]['operator'])->toBe('in_range');
    // 5 * 100 = 500, max(500, 500) = 500. Bound stays at the floor.
    expect($matchers[1]['expected'])->toBe([0, 500]);
});

it('floors the response_time_ms bound at 500ms even for very fast responses', function (): void {
    $result = (new ExpectedSampleBuilder())->buildFromSample(
        sampleBody: '{}',
        responseStatus: 200,
        timingMs: 10,
        strictness: 'strict',
    );

    expect($result['matchers'][1]['expected'])->toBe([0, 500]);
});

it('5x amplifies the bound for slow responses (timingMs=200 -> upper=1000)', function (): void {
    $result = (new ExpectedSampleBuilder())->buildFromSample(
        sampleBody: '{}',
        responseStatus: 200,
        timingMs: 200,
        strictness: 'strict',
    );

    expect($result['matchers'][1]['expected'])->toBe([0, 1000]);
});

it('handles lists by inferring items from the first element', function (): void {
    $sample = [['id' => 1, 'name' => 'a'], ['id' => 2, 'name' => 'b']];
    $result = (new ExpectedSampleBuilder())->buildFromSample(
        sampleBody: json_encode($sample),
        responseStatus: 200,
        timingMs: 10,
        strictness: 'strict',
    );

    expect($result['schema']['type'])->toBe('array');
    expect($result['schema']['items']['type'])->toBe('object');
    expect($result['schema']['items']['properties']['id']['type'])->toBe('integer');
    expect($result['schema']['items']['properties']['name']['type'])->toBe('string');
});

it('handles nested objects recursively', function (): void {
    $sample = ['user' => ['email' => 'a@b.c', 'verified' => true]];
    $result = (new ExpectedSampleBuilder())->buildFromSample(
        sampleBody: json_encode($sample),
        responseStatus: 200,
        timingMs: 10,
        strictness: 'strict',
    );

    expect($result['schema']['properties']['user']['type'])->toBe('object');
    expect($result['schema']['properties']['user']['properties']['email']['type'])->toBe('string');
    expect($result['schema']['properties']['user']['properties']['verified']['type'])->toBe('boolean');
});
