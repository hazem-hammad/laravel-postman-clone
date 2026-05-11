<?php

use HazemHammad\PostmanClone\Services\Collections\Dto\Request;
use HazemHammad\PostmanClone\Services\Running\Filters\RequestFilter;

function makeDtoRequest(string $name): Request
{
    return new Request(
        id: 'req',
        name: $name,
        method: 'GET',
        url: 'https://example.test',
        headers: [],
        params: [],
        bodyMode: null,
        body: null,
        auth: null,
    );
}

it('matches everything when expression is null or blank', function (): void {
    expect((new RequestFilter(null))->matches(makeDtoRequest('Anything')))->toBeTrue();
    expect((new RequestFilter(''))->matches(makeDtoRequest('Anything')))->toBeTrue();
    expect((new RequestFilter('   '))->matches(makeDtoRequest('Anything')))->toBeTrue();
});

it('matches case-insensitive substring of the request name (name: form)', function (): void {
    $filter = new RequestFilter('name:smoke');
    expect($filter->matches(makeDtoRequest('Smoke A')))->toBeTrue();
    expect($filter->matches(makeDtoRequest('Regression B')))->toBeFalse();
});

it('treats a bare substring as a name match', function (): void {
    $filter = new RequestFilter('smoke');
    expect($filter->matches(makeDtoRequest('SMOKE TEST')))->toBeTrue();
    expect($filter->matches(makeDtoRequest('Other')))->toBeFalse();
});

it('throws RuntimeException on tag: filter so the SPA modal can surface it', function (): void {
    $filter = new RequestFilter('tag:critical');
    expect(fn () => $filter->matches(makeDtoRequest('Anything')))
        ->toThrow(
            \RuntimeException::class,
            'tag: filter is not supported until requests carry tags (v0.4.7 / v0.6). Use name:<substring> or a bare substring.'
        );
});
