<?php

use HazemHammad\PostmanClone\Support\Storage;

beforeEach(function () {
    config()->set('postman-clone.access.enabled_environments', [app()->environment()]);
    config()->set('postman-clone.theme.tokens', [
        '--pc-primary' => '#FF6B35',
        '--pc-primary-text' => '#FFFFFF',
        '--pc-status-success' => '#16a34a',
        '--pc-bg' => '#1c1c1e',
    ]);
    Storage::ensureDir();
    @unlink(Storage::themeOverridePath());
});

it('returns the config defaults when no override file exists', function () {
    $res = $this->getJson('/postman/api/theme');

    $res->assertStatus(200);
    expect($res->json('tokens.--pc-primary'))->toBe('#FF6B35');
    expect($res->json('tokens.--pc-bg'))->toBe('#1c1c1e');
    expect($res->json('overrides'))->toBe([]);
    expect($res->json('defaults.--pc-primary'))->toBe('#FF6B35');
});

it('writes overrides on PUT and merges them into the returned tokens map', function () {
    $res = $this->putJson('/postman/api/theme', [
        'tokens' => [
            '--pc-primary' => '#ff0000',
            '--pc-bg' => '#000000',
        ],
    ]);

    $res->assertStatus(200);
    expect($res->json('tokens.--pc-primary'))->toBe('#ff0000');
    expect($res->json('tokens.--pc-bg'))->toBe('#000000');
    // Untouched tokens still come from config defaults.
    expect($res->json('tokens.--pc-status-success'))->toBe('#16a34a');
    expect($res->json('tokens.--pc-primary-text'))->toBe('#FFFFFF');
    expect($res->json('overrides.--pc-primary'))->toBe('#ff0000');

    $stored = json_decode(file_get_contents(Storage::themeOverridePath()), true);
    expect($stored['--pc-primary'])->toBe('#ff0000');
    expect($stored['--pc-bg'])->toBe('#000000');
});

it('drops keys not present in the config defaults whitelist on PUT', function () {
    $this->putJson('/postman/api/theme', [
        'tokens' => [
            '--pc-primary' => '#abcdef',
            '--pc-not-a-real-token' => 'oops',
        ],
    ])->assertStatus(200);

    $stored = json_decode(file_get_contents(Storage::themeOverridePath()), true);
    expect($stored)->toHaveKey('--pc-primary');
    expect($stored)->not->toHaveKey('--pc-not-a-real-token');
});

it('removes the override file on DELETE and returns config defaults', function () {
    file_put_contents(Storage::themeOverridePath(), json_encode([
        '--pc-primary' => '#ff0000',
    ]));

    $res = $this->deleteJson('/postman/api/theme');

    $res->assertStatus(200);
    expect(is_file(Storage::themeOverridePath()))->toBeFalse();
    expect($res->json('tokens.--pc-primary'))->toBe('#FF6B35');
    expect($res->json('overrides'))->toBe([]);
});

it('config-level token still wins when not overridden', function () {
    // Only --pc-primary overridden; other tokens must still reflect the
    // config-level values, not vanish.
    file_put_contents(Storage::themeOverridePath(), json_encode([
        '--pc-primary' => '#123456',
    ]));

    $res = $this->getJson('/postman/api/theme');

    $res->assertStatus(200);
    expect($res->json('tokens.--pc-primary'))->toBe('#123456');
    expect($res->json('tokens.--pc-primary-text'))->toBe('#FFFFFF');
    expect($res->json('tokens.--pc-status-success'))->toBe('#16a34a');
});

it('validates tokens must be a map of strings on PUT', function () {
    $this->putJson('/postman/api/theme', ['tokens' => 'not-an-array'])
        ->assertStatus(422);

    $this->putJson('/postman/api/theme', ['tokens' => ['--pc-primary' => ['nope']]])
        ->assertStatus(422);
});

it('includes the merged tokens block in the Blade bootstrap blob', function () {
    file_put_contents(Storage::themeOverridePath(), json_encode([
        '--pc-primary' => '#deadbe',
    ]));

    $res = $this->get('/postman');

    $res->assertOk();
    $res->assertSee('"--pc-primary":"#deadbe"', escape: false);
});
