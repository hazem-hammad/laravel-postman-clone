<?php

return [
    'route' => [
        'prefix' => 'postman',
    ],

    'access' => [
        'enabled_environments' => ['local'],
        'middleware' => [],
        'gate' => null,
    ],

    'theme' => [
        'primary_color' => '#0B5FFF',
        'primary_text' => '#FFFFFF',
        'app_name' => 'Postman Clone',
        'logo_url' => null,
        'favicon_url' => null,
        'default_mode' => 'system',

        // v0.7.7 — editable design tokens. The keys here mirror the
        // `--pc-*` CSS custom properties defined in
        // `resources/spa/src/styles/index.css`. Per-developer overrides
        // live in `storage/postman-clone/theme.local.json` (gitignored)
        // and are merged on top of these defaults at boot — see
        // ThemeOverrideReader.
        'tokens' => [
            '--pc-primary'        => '#FF6B35',
            '--pc-primary-text'   => '#FFFFFF',
            '--pc-status-success' => '#16a34a',
            '--pc-status-error'   => '#dc2626',
            '--pc-status-warn'    => '#d97706',
            '--pc-status-info'    => '#2563eb',
            '--pc-fg'             => '#e4e4e7',
            '--pc-bg'             => '#1c1c1e',
            '--pc-surface'        => '#232325',
        ],
    ],

    // Front-end runtime feature flags — exposed to the SPA via the
    // bootstrap script. Useful for short-lived cutovers where you want
    // the option to revert without rebuilding the SPA bundle.
    'editor' => [
        // Re-enable the legacy textarea-overlay JSON editor used before
        // v0.2.2 in case Monaco breaks for an embed/CSP context. Will be
        // removed in v0.3 once Monaco has shipped one release.
        'experimental_legacy_textarea' => false,
    ],

    'storage' => [
        // v0.4.6 — picks the StorageInterface implementation used by
        // HistoryRecorder. `database` writes through to the Run model
        // (the historical behaviour); `memory` keeps rows in-process,
        // intended for CI runs that don't need persisted history.
        'driver' => env('POSTMAN_CLONE_STORAGE_DRIVER', 'database'),

        // Backing-store driver for the `database` mode above. `sqlite`
        // (default) is the package's own file-backed connection; any
        // other value falls through to the host app's default
        // `database.connections.*` entry.
        'connection_driver' => env('POSTMAN_CLONE_STORAGE', 'sqlite'),
        'connection' => null,
        'sqlite' => [
            'path' => storage_path('postman-clone/history.sqlite'),
        ],
        'table_prefix' => 'postman_clone_',
    ],

    'collections' => [
        // base_path('docs/postman/collection.postman_collection.json'),
    ],

    'environments' => [
        // 'local' => [
        //     'base_url' => 'http://localhost:8000/api/v1',
        //     'token' => env('POSTMAN_CLONE_LOCAL_TOKEN'),
        // ],
    ],

    'default_environment' => null,

    'execution' => [
        'timeout_seconds' => 30,
        'response_body_cap_mb' => 5,
        // v0.7.3 — when a response exceeds `response_body_cap_mb`, the
        // executor spills it to a temp file under
        // `storage/postman-clone/response-bodies/` instead of dropping the
        // tail. This cap is the hard ceiling on streamed bodies; bytes
        // past it are still discarded with `body_truncated: true`.
        'max_streamed_body_mb' => 50,
        'follow_redirects' => true,
        'max_redirects' => 5,
        'verify_tls' => true,
    ],

    'history' => [
        'retain_days' => 14,
        'retain_max_rows' => 5000,
    ],

    // Show the current git branch in the SPA's top bar so it's obvious
    // which checkout the displayed Postman collection corresponds to.
    // Defaults to base_path() — the host Laravel app's repo. Point it
    // elsewhere when the collection lives in a parent monorepo, e.g.
    // base_path('..') for a backend submodule whose collection is in
    // ../docs/postman/.
    'git_branch' => [
        'enabled' => true,
        'path' => null, // null → base_path()
    ],

    'github' => [
        'enabled' => env('POSTMAN_CLONE_GITHUB_CLIENT_ID') !== null,
        'client_id' => env('POSTMAN_CLONE_GITHUB_CLIENT_ID'),
        'client_secret' => env('POSTMAN_CLONE_GITHUB_CLIENT_SECRET'),
        'repo' => env('POSTMAN_CLONE_GITHUB_REPO'),
        'default_assignee' => env('POSTMAN_CLONE_GITHUB_DEFAULT_ASSIGNEE'),
        'allow_public_repo_scope' => env('POSTMAN_CLONE_GITHUB_ALLOW_PUBLIC_REPO_SCOPE', false),
        'oauth_state_ttl' => 600,
        'thread_cache_ttl' => 60,
        'collaborators_cache_ttl' => 86400,
        'repo_access_recheck_interval' => 86400,
        'thread_html_cap_bytes' => 1048576, // 1 MB
        'api_base' => 'https://api.github.com',
        'oauth_authorize_url' => 'https://github.com/login/oauth/authorize',
        'oauth_token_url' => 'https://github.com/login/oauth/access_token',
    ],
];
