<?php

use HazemHammad\PostmanClone\Services\Chains\Chain;
use HazemHammad\PostmanClone\Services\Chains\ChainLoader;
use HazemHammad\PostmanClone\Services\Chains\ChainStep;

function chainFixture(string $name): string
{
    return __DIR__.'/../../Fixtures/chains/'.$name;
}

it('loads bare-request chain', function (): void {
    $chain = ChainLoader::loadFromFile(chainFixture('bare-request.chain.yml'));

    expect($chain)->toBeInstanceOf(Chain::class);
    expect($chain->id)->toBe('bare-request');
    expect($chain->name)->toBe('Bare request');
    expect($chain->steps)->toHaveCount(1);
    expect($chain->steps[0]->type)->toBe(ChainStep::TYPE_REQUEST);
    expect($chain->steps[0]->requestId())->toBe('orders-list');
});

it('loads extract chain', function (): void {
    $chain = ChainLoader::loadFromFile(chainFixture('extract.chain.yml'));

    expect($chain->steps)->toHaveCount(2);
    expect($chain->steps[1]->isExtract())->toBeTrue();
    expect($chain->steps[1]->jsonpath())->toBe('$.data.token');
    expect($chain->steps[1]->as())->toBe('access_token');
});

it('loads set step using $ref', function (): void {
    $chain = ChainLoader::loadFromFile(chainFixture('set-ref.chain.yml'));

    expect($chain->steps)->toHaveCount(4);
    expect($chain->steps[2]->isSet())->toBeTrue();
    expect($chain->steps[2]->ref())->toBe('$.scope.access_token');
    expect($chain->steps[2]->hasValue())->toBeFalse();
    expect($chain->steps[3]->hasValue())->toBeTrue();
    expect($chain->steps[3]->value())->toBe(25);
});

it('loads assert chain with matcher list', function (): void {
    $chain = ChainLoader::loadFromFile(chainFixture('assert.chain.yml'));

    expect($chain->steps[1]->isAssert())->toBeTrue();
    $matchers = $chain->steps[1]->matchers();
    expect($matchers)->toBeArray();
    expect($matchers)->toHaveCount(2);
    expect($matchers[0]['kind'])->toBe('status_equals');
});

it('loads delay chain', function (): void {
    $chain = ChainLoader::loadFromFile(chainFixture('delay.chain.yml'));

    expect($chain->steps[1]->isDelay())->toBeTrue();
    expect($chain->steps[1]->ms())->toBe(500);
});

it('loads on-fail variants (stop, continue, retry)', function (string $file, string $policy): void {
    $chain = ChainLoader::loadFromFile(chainFixture($file));

    expect($chain->steps[0]->onFail())->not->toBeNull();
    expect($chain->steps[0]->onFail()['policy'])->toBe($policy);
})->with([
    ['on-fail-stop.chain.yml', 'stop'],
    ['on-fail-continue.chain.yml', 'continue'],
    ['on-fail-retry.chain.yml', 'retry'],
]);

it('loads the multi-step login flow end to end', function (): void {
    $chain = ChainLoader::loadFromFile(chainFixture('login-flow.chain.yml'));

    expect($chain->id)->toBe('login-then-list-orders');
    expect($chain->defaultEnvironment)->toBe('staging');
    expect($chain->steps)->toHaveCount(7);

    $types = array_map(static fn (ChainStep $s): string => $s->type, $chain->steps);
    expect($types)->toBe(['request', 'extract', 'assert', 'set', 'delay', 'request', 'assert']);
});

it('rejects a chain with an unknown extra field', function (): void {
    ChainLoader::loadFromFile(chainFixture('invalid-extra-field.chain.yml'));
})->throws(InvalidArgumentException::class, 'schema validation');

it('rejects a chain that is missing a required field', function (): void {
    ChainLoader::loadFromFile(chainFixture('invalid-missing-required.chain.yml'));
})->throws(InvalidArgumentException::class, 'schema validation');

it('produces identical Chain DTOs for equivalent YAML and JSON sources', function (): void {
    $fromYaml = ChainLoader::loadFromFile(chainFixture('bare-request.chain.yml'));
    $fromJson = ChainLoader::loadFromFile(chainFixture('format-json.chain.json'));

    expect($fromYaml->toArray())->toBe($fromJson->toArray());
});

it('errors with a clear message when the file does not exist', function (): void {
    ChainLoader::loadFromFile(chainFixture('does-not-exist.chain.yml'));
})->throws(InvalidArgumentException::class, 'Chain file not found');

it('errors when the extension is unsupported', function (): void {
    $tmp = tempnam(sys_get_temp_dir(), 'chain-');
    rename($tmp, $tmp.'.txt');
    file_put_contents($tmp.'.txt', 'id: x');

    try {
        ChainLoader::loadFromFile($tmp.'.txt');
    } finally {
        @unlink($tmp.'.txt');
    }
})->throws(InvalidArgumentException::class, 'unsupported extension');
