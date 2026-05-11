<?php

namespace HazemHammad\PostmanClone\Tests;

use HazemHammad\PostmanClone\PostmanCloneServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            PostmanCloneServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.env', 'local');
        $app['config']->set('postman-clone.storage.driver', 'database');
        $app['config']->set('postman-clone.storage.connection_driver', 'sqlite');
        $app['config']->set('postman-clone.storage.sqlite.path', ':memory:');
        $app['config']->set('session.driver', 'array');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--database' => 'postman_clone_storage'])->run();

        $overridePath = storage_path('postman-clone/environments.local.json');
        if (file_exists($overridePath)) {
            @unlink($overridePath);
        }
    }

    protected function fixturePath(string $name): string
    {
        return __DIR__ . '/Fixtures/' . $name;
    }

    protected function fixtureContents(string $name): string
    {
        return file_get_contents($this->fixturePath($name));
    }
}
