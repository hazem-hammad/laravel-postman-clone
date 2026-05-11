<?php

namespace HazemHammad\PostmanClone\Services\Sharing;

use HazemHammad\PostmanClone\Services\Collections\Dto\Request;

/**
 * v0.5.7 — write side of the Postman v2.1 schema, scoped to a single
 * request item. Mirrors the read shapes in `PostmanV21Parser` so the
 * exported JSON, wrapped in a minimal collection envelope, round-trips
 * back through the parser without information loss.
 *
 * Output shape (one item, NOT a full collection):
 *
 *   {
 *     "name": "...",
 *     "request": {
 *       "method": "POST",
 *       "header": [...],
 *       "url":    {"raw": "...", "host": [...], "path": [...], "query": [...]},
 *       "body":   {"mode": "raw|urlencoded|formdata|file", ...},
 *       "auth":   {"type": "bearer|basic|apikey|oauth2", ...}
 *     },
 *     "event":         [/* assertions test-script shim, when present *\/],
 *     "postman_clone": {"assertions": [...]}
 *   }
 *
 * Body mode names are translated back to Postman's spelling — the
 * executor uses `form-data` / `binary` internally, Postman v2.1 calls
 * the same shapes `formdata` / `file`. Multipart file rows are written
 * back as `{key, src, type: 'file'}` (Postman's storage convention)
 * rather than the executor's `{key, value, type: 'file'}`.
 *
 * Assertions are persisted twice on purpose: the `postman_clone` key is
 * the canonical home, and the `event` block is the v2.1 shim that
 * survives a round-trip through Postman.app (which strips unknown
 * top-level keys but preserves `event` verbatim — see
 * `PostmanV21Parser::parseAssertions`).
 */
class PostmanFragmentExporter
{
    /**
     * Render a single-item Postman v2.1 JSON fragment.
     */
    public function export(Request $request): string
    {
        $item = [
            'name' => $request->name,
            'request' => [
                'method' => strtoupper($request->method),
                'header' => $this->headers($request->headers),
                'url' => $this->url($request->url, $request->params),
            ],
        ];

        $body = $this->body($request->bodyMode, $request->body);
        if ($body !== null) {
            $item['request']['body'] = $body;
        }

        $auth = $this->auth($request->auth);
        if ($auth !== null) {
            $item['request']['auth'] = $auth;
        }

        if (!empty($request->assertions)) {
            $item['postman_clone'] = ['assertions' => array_values($request->assertions)];
            $item['event'] = [$this->assertionShimEvent($request->assertions)];
        }

        return (string) json_encode(
            $item,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT,
        );
    }

    /**
     * @param array<int, array{key:string,value:string,disabled?:bool}> $headers
     * @return array<int, array<string, mixed>>
     */
    protected function headers(array $headers): array
    {
        $out = [];
        foreach ($headers as $h) {
            $row = [
                'key' => (string) $h['key'],
                'value' => (string) $h['value'],
            ];
            if (!empty($h['disabled'])) {
                $row['disabled'] = true;
            }
            $out[] = $row;
        }
        return $out;
    }

    /**
     * Build the Postman v2.1 `url` object: `raw` plus parsed `host`/`path`/
     * `query` arrays. The parser only reads `raw` and `query` so we keep
     * `host`/`path` best-effort — they aid human readability in Postman.app
     * but aren't load-bearing for round-trip fidelity.
     *
     * Query params come from the explicit `params` array (the executor's
     * model — params live separately from the URL string), NOT from any
     * `?` segment baked into the URL. If the URL also contains a query
     * string, we leave it inside `raw` and append the params separately,
     * matching how `PostmanV21Parser::parseRequest` reads them back.
     *
     * @param array<int, array{key:string,value:string,disabled?:bool}> $params
     * @return array<string, mixed>
     */
    protected function url(string $url, array $params): array
    {
        $raw = $url;
        $out = ['raw' => $raw];

        // host + path are best-effort: only emitted when the URL parses
        // into a fully-qualified shape. Template tokens like `{{host}}`
        // come through `parse_url` as a host, so this still works for the
        // common Postman-variable pattern.
        $parts = @parse_url($raw);
        if (is_array($parts) && isset($parts['host'])) {
            $out['host'] = $this->splitHost((string) $parts['host']);
            $out['path'] = $this->splitPath((string) ($parts['path'] ?? ''));
        }

        $queryRows = [];
        foreach ($params as $p) {
            $row = [
                'key' => (string) $p['key'],
                'value' => (string) $p['value'],
            ];
            if (!empty($p['disabled'])) {
                $row['disabled'] = true;
            }
            $queryRows[] = $row;
        }
        if ($queryRows !== []) {
            $out['query'] = $queryRows;
        }

        return $out;
    }

    /**
     * @return array<int, string>
     */
    protected function splitHost(string $host): array
    {
        // Postman stores host segments split on `.` so a templated host
        // like `{{host}}` lands as a single-element array. Empty strings
        // are filtered to avoid leading-dot artefacts.
        return array_values(array_filter(
            explode('.', $host),
            fn (string $s): bool => $s !== '',
        ));
    }

    /**
     * @return array<int, string>
     */
    protected function splitPath(string $path): array
    {
        if ($path === '' || $path === '/') {
            return [];
        }
        return array_values(array_filter(
            explode('/', $path),
            fn (string $s): bool => $s !== '',
        ));
    }

    /**
     * Translate the executor's body shape back to Postman v2.1:
     *   - raw        → {mode:'raw', raw:string, options:{raw:{language:'json'|'text'}}}
     *   - urlencoded → {mode:'urlencoded', urlencoded:[...]}
     *   - form-data  → {mode:'formdata', formdata:[...]} — file rows use `src`
     *   - binary     → {mode:'file', file:{src:path}}
     *
     * Returns null when there's no body to write (avoids emitting a stub
     * `body: {}` object that Postman.app would treat as raw-empty).
     *
     * @return array<string, mixed>|null
     */
    protected function body(?string $mode, mixed $body): ?array
    {
        if ($mode === null || $mode === '') {
            return null;
        }

        if ($mode === 'raw') {
            $raw = is_string($body) ? $body : '';
            return [
                'mode' => 'raw',
                'raw' => $raw,
                // language hint helps Postman pick syntax highlighting;
                // detect JSON cheaply so most APIs get the right hint
                // without us forcing the user to declare it.
                'options' => [
                    'raw' => ['language' => $this->guessRawLanguage($raw)],
                ],
            ];
        }

        if ($mode === 'urlencoded' && is_array($body)) {
            return [
                'mode' => 'urlencoded',
                'urlencoded' => array_map(
                    function (array $row): array {
                        $out = [
                            'key' => (string) ($row['key'] ?? ''),
                            'value' => (string) ($row['value'] ?? ''),
                            'type' => 'text',
                        ];
                        if (!empty($row['disabled'])) {
                            $out['disabled'] = true;
                        }
                        return $out;
                    },
                    array_values($body),
                ),
            ];
        }

        if ($mode === 'form-data' && is_array($body)) {
            return [
                'mode' => 'formdata',
                'formdata' => array_map(
                    function (array $row): array {
                        $type = ($row['type'] ?? 'text') === 'file' ? 'file' : 'text';
                        if ($type === 'file') {
                            // Postman convention: file rows carry `src`,
                            // not `value`. The parser inverts this on read.
                            $out = [
                                'key' => (string) ($row['key'] ?? ''),
                                'src' => (string) ($row['value'] ?? ''),
                                'type' => 'file',
                            ];
                        } else {
                            $out = [
                                'key' => (string) ($row['key'] ?? ''),
                                'value' => (string) ($row['value'] ?? ''),
                                'type' => 'text',
                            ];
                        }
                        if (!empty($row['disabled'])) {
                            $out['disabled'] = true;
                        }
                        if (isset($row['filename']) && $row['filename'] !== '') {
                            $out['filename'] = (string) $row['filename'];
                        }
                        return $out;
                    },
                    array_values($body),
                ),
            ];
        }

        if ($mode === 'binary') {
            $src = is_string($body) ? $body : '';
            return [
                'mode' => 'file',
                'file' => ['src' => $src],
            ];
        }

        return null;
    }

    protected function guessRawLanguage(string $raw): string
    {
        $trimmed = ltrim($raw);
        if ($trimmed === '') {
            return 'text';
        }
        $first = $trimmed[0];
        if ($first === '{' || $first === '[') {
            return 'json';
        }
        return 'text';
    }

    /**
     * Translate the executor's typed-union auth scheme back to Postman's
     * `{type, <type>: [{key,value,type}, ...]}` row shape. Mirrors
     * `PostmanV21Parser::normalizeAuth` exactly — every field that the
     * parser pulls out, we put back in.
     *
     * @param array<string, mixed>|null $auth
     * @return array<string, mixed>|null
     */
    protected function auth(?array $auth): ?array
    {
        if ($auth === null) {
            return null;
        }
        $type = $auth['type'] ?? null;
        if (!is_string($type) || $type === '' || $type === 'none') {
            return null;
        }

        $rows = function (array $pairs): array {
            $out = [];
            foreach ($pairs as $key => $value) {
                $out[] = [
                    'key' => (string) $key,
                    'value' => (string) ($value ?? ''),
                    'type' => 'string',
                ];
            }
            return $out;
        };

        switch ($type) {
            case 'bearer':
                return [
                    'type' => 'bearer',
                    'bearer' => $rows(['token' => $auth['token'] ?? '']),
                ];

            case 'basic':
                return [
                    'type' => 'basic',
                    'basic' => $rows([
                        'username' => $auth['username'] ?? '',
                        'password' => $auth['password'] ?? '',
                    ]),
                ];

            case 'api_key':
                $in = ($auth['in'] ?? 'header') === 'query' ? 'query' : 'header';
                return [
                    'type' => 'apikey',
                    'apikey' => $rows([
                        'key' => $auth['key'] ?? '',
                        'value' => $auth['value'] ?? '',
                        'in' => $in,
                    ]),
                ];

            case 'oauth2_client_credentials':
                return [
                    'type' => 'oauth2',
                    'oauth2' => $rows([
                        'accessTokenUrl' => $auth['token_url'] ?? '',
                        'clientId' => $auth['client_id'] ?? '',
                        'clientSecret' => $auth['client_secret'] ?? '',
                        'scope' => $auth['scope'] ?? '',
                        'grant_type' => 'client_credentials',
                    ]),
                ];
        }

        return null;
    }

    /**
     * Build the v2.1 `event[]` shim entry that mirrors the assertions in
     * a Postman.app-survivable form. The payload is a single commented
     * line beginning with `// {` — `PostmanV21Parser::parseAssertions`
     * decodes the JSON after the `// ` prefix when the native
     * `postman_clone` block has been stripped (e.g. round-tripped
     * through Postman's export).
     *
     * @param array<int, array<string, mixed>> $assertions
     * @return array<string, mixed>
     */
    protected function assertionShimEvent(array $assertions): array
    {
        $payload = (string) json_encode(
            ['assertions' => array_values($assertions)],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
        return [
            'listen' => 'test',
            'script' => [
                'type' => 'text/javascript',
                'exec' => [
                    '// postman-clone:v2.1-shim',
                    '// ' . $payload,
                ],
            ],
        ];
    }
}
