<?php

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Storage\DatabaseStorage;
use HazemHammad\PostmanClone\Services\Storage\MemoryStorage;
use HazemHammad\PostmanClone\Services\Storage\StorageInterface;

it('memory driver records runs without touching the database', function (): void {
    $before = Run::count();
    $storage = new MemoryStorage();

    $id = $storage->writeRun([
        'method' => 'GET',
        'url_raw' => 'https://x',
        'url_resolved' => 'https://x',
        'response_status' => 200,
    ]);

    expect($id)->toBeInt()->toBeGreaterThan(0);
    expect($storage->find($id))->toMatchArray([
        'method' => 'GET',
        'response_status' => 200,
    ]);
    // No DB writes from the memory driver.
    expect(Run::count())->toBe($before);
});

it('database driver writes through to the Run model', function (): void {
    $storage = new DatabaseStorage();

    $id = $storage->writeRun([
        'method' => 'POST',
        'url_raw' => 'https://y',
        'url_resolved' => 'https://y',
        'request_payload_json' => ['headers' => [], 'params' => [], 'body_mode' => null, 'body' => null, 'auth' => null],
        'response_status' => 201,
    ]);

    expect(Run::find($id))->not->toBeNull();
    expect(Run::find($id)->method)->toBe('POST');
});

it('service provider resolves StorageInterface based on config', function (): void {
    config()->set('postman-clone.storage.driver', 'memory');
    $this->app->forgetInstance(StorageInterface::class);
    expect($this->app->make(StorageInterface::class))->toBeInstanceOf(MemoryStorage::class);

    config()->set('postman-clone.storage.driver', 'database');
    $this->app->forgetInstance(StorageInterface::class);
    expect($this->app->make(StorageInterface::class))->toBeInstanceOf(DatabaseStorage::class);
});
