<?php

use HazemHammad\PostmanClone\Services\Collections\CollectionLinter;
use HazemHammad\PostmanClone\Services\Collections\Dto\Collection;
use HazemHammad\PostmanClone\Services\Collections\Dto\Folder;
use HazemHammad\PostmanClone\Services\Collections\Dto\Request;

/**
 * v0.7.9 — soft-validation pass surfaced as a dismissable banner in the
 * SPA. Each rule is covered in isolation here; the controller-level
 * dismissal flow is covered in the SPA component test alongside the
 * banner UI.
 */
function makeRequest(string $id, string $name, string $url = 'https://api.example.com', string $body = ''): Request
{
    return new Request(
        id: $id,
        name: $name,
        method: 'GET',
        url: $url,
        headers: [],
        params: [],
        bodyMode: null,
        body: $body === '' ? null : $body,
        auth: null,
        assertions: [],
    );
}

it('flags a >1000-request flat structure with zero folders', function () {
    $items = [];
    for ($i = 0; $i < 1001; $i++) {
        $items[] = makeRequest("r-$i", "Request $i");
    }
    $flat = new Collection(id: 'c1', name: 'Flat', description: null, variables: [], items: $items);

    $small = new Collection(
        id: 'c2',
        name: 'Small',
        description: null,
        variables: [],
        items: [makeRequest('a', 'A'), makeRequest('b', 'B')],
    );

    $foldered = new Collection(
        id: 'c3',
        name: 'Foldered',
        description: null,
        variables: [],
        items: [
            new Folder(id: 'f1', name: 'Group', items: array_map(
                fn (int $i) => makeRequest("g-$i", "Req $i"),
                range(0, 1100),
            )),
        ],
    );

    $linter = new CollectionLinter();

    $flatWarnings = $linter->lint($flat);
    $smallWarnings = $linter->lint($small);
    $folderedWarnings = $linter->lint($foldered);

    expect(array_column($flatWarnings, 'rule'))->toContain('flat_structure');
    expect(array_column($smallWarnings, 'rule'))->not->toContain('flat_structure');
    // Foldered case must NOT warn — the rule fires only when zero folders
    // exist; otherwise grouping at 1k+ is the user's prerogative.
    expect(array_column($folderedWarnings, 'rule'))->not->toContain('flat_structure');
});

it('flags duplicate request names within the same folder but not across folders', function () {
    $collection = new Collection(
        id: 'c1',
        name: 'Dupes',
        description: null,
        variables: [],
        items: [
            new Folder(id: 'fa', name: 'Auth', items: [
                makeRequest('a-1', 'Login'),
                makeRequest('a-2', 'Login'),     // dup within Auth
                makeRequest('a-3', 'Refresh'),
            ]),
            new Folder(id: 'fb', name: 'Users', items: [
                makeRequest('b-1', 'Login'),     // not a dup (different folder)
                makeRequest('b-2', 'Get'),
            ]),
        ],
    );

    $warnings = (new CollectionLinter())->checkDuplicateRequestNames($collection);

    expect($warnings)->toHaveCount(1);
    expect($warnings[0]['rule'])->toBe('duplicate_request_name');
    expect($warnings[0]['context']['folder_path'])->toBe('/Auth');
    expect($warnings[0]['context']['name'])->toBe('Login');
    expect($warnings[0]['context']['count'])->toBe(2);
});

it('flags environment variables declared but never referenced in any request', function () {
    $collection = new Collection(
        id: 'c1',
        name: 'Unused',
        description: null,
        variables: [],
        items: [
            makeRequest('r-1', 'Get', 'https://api.example.com/items?token={{ token }}'),
            makeRequest('r-2', 'Create', 'https://api.example.com/items', '{"x":"{{base_url}}"}'),
        ],
    );

    $env = [
        // Two referenced (via `{{token}}` and `{{base_url}}`), one unused.
        'token' => ['value' => 'abc', 'is_secret' => true, 'source' => 'config'],
        'base_url' => ['value' => 'https://api.example.com', 'is_secret' => false, 'source' => 'config'],
        'stale_flag' => ['value' => '1', 'is_secret' => false, 'source' => 'config'],
        // Collection-sourced rows are exempt from this rule — they're
        // implicit defaults, not env-level config that should be pruned.
        'collection_only' => ['value' => 'x', 'is_secret' => false, 'source' => 'collection'],
    ];

    $warnings = (new CollectionLinter())->checkUnusedEnvironmentVariables($collection, $env);

    $names = array_map(fn ($w) => $w['context']['name'], $warnings);
    expect($names)->toEqual(['stale_flag']);
});

