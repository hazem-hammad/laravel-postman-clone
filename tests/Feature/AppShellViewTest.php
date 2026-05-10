<?php

it('renders the workspace shell HTML without Blade compilation errors', function (): void {
    $response = $this->get('/postman');

    $response->assertOk();
    $response->assertSee('window.__POSTMAN_CLONE__', escape: false);
    $response->assertSee('"theme"', escape: false);
    $response->assertSee('"route_prefix":"postman"', escape: false);
    $response->assertSee('"editor"', escape: false);
});

it('embeds the editor config block including the experimental_legacy_textarea flag', function (): void {
    $response = $this->get('/postman');

    $response->assertOk();
    $response->assertSee('"experimental_legacy_textarea":false', escape: false);
});

it('renders even when the legacy editor flag is true', function (): void {
    config()->set('postman-clone.editor.experimental_legacy_textarea', true);

    $response = $this->get('/postman');

    $response->assertOk();
    $response->assertSee('"experimental_legacy_textarea":true', escape: false);
});

it('renders the SPA bundle <script> tag when the manifest exposes a JS entry', function (): void {
    $response = $this->get('/postman');

    $response->assertOk();
    // The pre-built dist always ships a JS entry; this guards against a
    // regression where the Blade @if($manifest['js']) block silently fails.
    $response->assertSee('type="module"', escape: false);
});
