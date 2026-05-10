<?php

it('returns the same resolved/unresolved set as the SPA tokenizer', function (): void {
    // The SPA tokenizer (`tokenizeWithVariables`) produces three states:
    // resolved (green), secret (blue, masked), unresolved (red, kept literal).
    // This test pins the server's preview map to match that contract — any
    // future drift here will surface a regression in token coloring fidelity.
    //
    // Secret detection uses the same trick as PreviewEndpointTest: writing
    // the value to a `$_SERVER` key whose name contains `TOKEN` flips the
    // resolver's `isSecretValue` heuristic.
    $_SERVER['POSTMAN_CLONE_TEST_TOKEN'] = 'sk-abc';

    config()->set('postman-clone.environments', [
        'test' => [
            'host' => 'api.example.com',
            'token' => 'sk-abc',
        ],
    ]);

    try {
        // Case 1 — both vars hit. SPA paints `host` green, `token` blue.
        // Server: substitutes both, then masks the secret in the response.
        $hit = $this->postJson('/postman/api/preview', [
            'url' => 'https://{{host}}/x?token={{token}}',
            'environment_id' => 'test',
        ]);
        $hit->assertOk();
        expect($hit->json('resolved_url'))
            ->toBe('https://api.example.com/x?token=••••••');
        expect($hit->json('unresolved_keys'))->toEqual([]);

        // Case 2 — `ghost` misses. SPA paints it red and leaves the literal
        // `{{ghost}}` in place; server reports the same name in unresolved_keys.
        $miss = $this->postJson('/postman/api/preview', [
            'url' => 'https://{{host}}/x?missing={{ghost}}',
            'environment_id' => 'test',
        ]);
        $miss->assertOk();
        expect($miss->json('unresolved_keys'))->toEqual(['ghost']);
    } finally {
        unset($_SERVER['POSTMAN_CLONE_TEST_TOKEN']);
    }
});
