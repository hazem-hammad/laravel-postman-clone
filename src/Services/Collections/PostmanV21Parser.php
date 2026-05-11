<?php

namespace HazemHammad\PostmanClone\Services\Collections;

use HazemHammad\PostmanClone\Exceptions\InvalidCollectionException;
use HazemHammad\PostmanClone\Services\Collections\Dto\Collection;
use HazemHammad\PostmanClone\Services\Collections\Dto\Folder;
use HazemHammad\PostmanClone\Services\Collections\Dto\Request;

class PostmanV21Parser
{
    public function parse(string $json): Collection
    {
        try {
            $data = json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidCollectionException('Invalid JSON: ' . $e->getMessage());
        }

        if (! is_array($data) || ! isset($data['info'])) {
            throw new InvalidCollectionException('Missing top-level "info" object');
        }

        $schema = $data['info']['schema'] ?? null;
        if (! is_string($schema) || ! str_contains($schema, 'collection/v2.1')) {
            throw new InvalidCollectionException(
                'Unsupported or missing schema (expected v2.1.0): ' . ($schema ?? 'null')
            );
        }

        return new Collection(
            id: (string) ($data['info']['_postman_id'] ?? ''),
            name: (string) ($data['info']['name'] ?? 'Untitled'),
            description: $data['info']['description'] ?? null,
            variables: $this->parseVariables($data['variable'] ?? []),
            items: array_values(array_map(
                fn (array $item, int $idx) => $this->parseItem($item, '', $idx),
                $data['item'] ?? [],
                array_keys($data['item'] ?? [])
            )),
        );
    }

    /**
     * @param array<int, array<string,mixed>> $list
     * @return array<string,string>
     */
    protected function parseVariables(array $list): array
    {
        $out = [];
        foreach ($list as $row) {
            if (isset($row['key'])) {
                $out[(string) $row['key']] = (string) ($row['value'] ?? '');
            }
        }
        return $out;
    }

    /**
     * Parse one item. The path argument is the slash-joined names of the
     * ancestor folders, used to derive a stable id when _postman_id is
     * missing. Without this, ids would be random per parser run and any
     * client that captured one (e.g. via a deep-link URL) would break on
     * the next reload.
     */
    protected function parseItem(array $item, string $parentPath, int $index): Folder|Request
    {
        $name = (string) ($item['name'] ?? 'Unnamed');
        $path = $parentPath === '' ? $name : $parentPath . '/' . $name;

        if (isset($item['item']) && is_array($item['item'])) {
            return new Folder(
                id: $this->itemId($item, 'folder', $path, $index),
                name: $name,
                items: array_values(array_map(
                    fn (array $child, int $childIdx) => $this->parseItem($child, $path, $childIdx),
                    $item['item'],
                    array_keys($item['item'])
                )),
            );
        }

        return $this->parseRequest($item, $path, $index);
    }

    protected function parseRequest(array $item, string $path, int $index): Request
    {
        $req = $item['request'] ?? [];

        $url = $req['url'] ?? '';
        if (is_array($url)) {
            $url = (string) ($url['raw'] ?? '');
        }

        $method = strtoupper((string) ($req['method'] ?? 'GET'));

        return new Request(
            id: $this->itemId($item, 'request', $path . '|' . $method . '|' . $url, $index),
            name: (string) ($item['name'] ?? 'Request'),
            method: $method,
            url: (string) $url,
            headers: array_values(array_map(
                fn (array $h) => [
                    'key' => (string) ($h['key'] ?? ''),
                    'value' => (string) ($h['value'] ?? ''),
                    'disabled' => (bool) ($h['disabled'] ?? false),
                ],
                $req['header'] ?? []
            )),
            params: array_values(array_map(
                fn (array $q) => [
                    'key' => (string) ($q['key'] ?? ''),
                    'value' => (string) ($q['value'] ?? ''),
                    'disabled' => (bool) ($q['disabled'] ?? false),
                ],
                (is_array($req['url'] ?? null) ? ($req['url']['query'] ?? []) : [])
            )),
            bodyMode: $this->normalizeBodyMode($req['body']['mode'] ?? null),
            body: $this->normalizeBody($req['body'] ?? null),
            auth: $this->normalizeAuth($req['auth'] ?? null),
            assertions: $this->parseAssertions($item),
        );
    }

    /**
     * Read assertions from the request item using a two-tier strategy:
     *
     *   1. **Native shape** — `postman_clone.assertions[]` on the item.
     *      This is what this package writes on export and is preferred
     *      whenever present, regardless of any shim.
     *   2. **v2.1 shim fallback** — Postman.app strips unknown top-level
     *      keys on save/export, so a collection that round-trips through
     *      Postman.app loses `postman_clone`. To survive that, on export we
     *      additionally inline the same JSON payload as a commented-out
     *      line inside an `event[].script.exec` entry — Postman preserves
     *      the `event` block verbatim. Here we walk `event[]` entries
     *      whose `listen` is `test`, look at `script.exec` lines, and
     *      JSON-decode the first one starting with `// {`.
     *
     * Returns an empty list when neither shape yields valid assertions.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function parseAssertions(array $item): array
    {
        // Native shape wins on load.
        $native = $item['postman_clone']['assertions'] ?? null;
        if (is_array($native)) {
            return array_values(array_filter($native, 'is_array'));
        }

        // v2.1 shim fallback.
        $events = $item['event'] ?? null;
        if (! is_array($events)) {
            return [];
        }

        foreach ($events as $event) {
            if (! is_array($event) || ($event['listen'] ?? null) !== 'test') {
                continue;
            }
            $exec = $event['script']['exec'] ?? null;
            if (! is_array($exec)) {
                continue;
            }
            foreach ($exec as $line) {
                if (! is_string($line) || ! str_starts_with($line, '// {')) {
                    continue;
                }
                $payload = json_decode(substr($line, 3), true);
                if (is_array($payload)
                    && isset($payload['assertions'])
                    && is_array($payload['assertions'])
                ) {
                    return array_values(array_filter($payload['assertions'], 'is_array'));
                }
            }
        }

        return [];
    }

    /**
     * Translate the Postman v2.1 `auth` block to the typed scheme dict the
     * executor's `AuthSchemeApplier` consumes:
     *   - `bearer`  → `{type: 'bearer', token: string}`
     *   - `basic`   → `{type: 'basic', username: string, password: string}`
     *   - `apikey`  → `{type: 'api_key', in: 'header'|'query', key, value}`
     *   - `oauth2`  → `{type: 'oauth2_client_credentials', token_url,
     *                   client_id, client_secret, scope}`
     *
     * Each of those Postman blocks is an array of `{key, value, type}`
     * rows. We extract by key so a missing field gracefully maps to an
     * empty string rather than a hard parse failure — the executor is
     * defensive by design.
     *
     * @return array<string, mixed>|null
     */
    protected function normalizeAuth(mixed $auth): ?array
    {
        if (! is_array($auth)) {
            return null;
        }
        $type = $auth['type'] ?? null;
        if (! is_string($type) || $type === '' || $type === 'noauth') {
            return null;
        }

        $rowsToMap = function (mixed $rows): array {
            if (! is_array($rows)) {
                return [];
            }
            $out = [];
            foreach ($rows as $row) {
                if (! is_array($row) || ! isset($row['key'])) {
                    continue;
                }
                $out[(string) $row['key']] = isset($row['value']) ? (string) $row['value'] : '';
            }
            return $out;
        };

        switch ($type) {
            case 'bearer':
                $map = $rowsToMap($auth['bearer'] ?? null);
                return ['type' => 'bearer', 'token' => $map['token'] ?? ''];

            case 'basic':
                $map = $rowsToMap($auth['basic'] ?? null);
                return [
                    'type' => 'basic',
                    'username' => $map['username'] ?? '',
                    'password' => $map['password'] ?? '',
                ];

            case 'apikey':
                $map = $rowsToMap($auth['apikey'] ?? null);
                $where = ($map['in'] ?? 'header') === 'query' ? 'query' : 'header';
                return [
                    'type' => 'api_key',
                    'in' => $where,
                    'key' => $map['key'] ?? '',
                    'value' => $map['value'] ?? '',
                ];

            case 'oauth2':
                $map = $rowsToMap($auth['oauth2'] ?? null);
                // Postman v2.1 supports several OAuth2 grant types in one
                // block; we only execute client_credentials. Other grants
                // (authorization_code, password) require a browser flow that
                // doesn't fit the executor's headless model — preserve the
                // raw block so the SPA can still display it, but funnel
                // through client_credentials when that's the configured grant.
                return [
                    'type' => 'oauth2_client_credentials',
                    'token_url' => $map['accessTokenUrl'] ?? ($map['tokenUrl'] ?? ''),
                    'client_id' => $map['clientId'] ?? '',
                    'client_secret' => $map['clientSecret'] ?? '',
                    'scope' => $map['scope'] ?? null,
                ];
        }

        return null;
    }

    /**
     * Postman v2.1 spells multipart as `formdata` and binary as `file`,
     * but the executor (and the SPA editor) use `form-data` / `binary`.
     * Translate at the parser boundary so downstream code only ever sees
     * the executor-facing names.
     */
    protected function normalizeBodyMode(?string $mode): ?string
    {
        return match ($mode) {
            'formdata' => 'form-data',
            'file' => 'binary',
            default => $mode,
        };
    }

    /**
     * Normalize the body payload to the shape `RequestExecutor::assembleBody`
     * expects:
     *   - raw        → string
     *   - urlencoded → array<int, array{key,value,disabled?}>
     *   - form-data  → array<int, array{key,value,type,filename?,disabled?}>
     *                  (file rows in Postman use `src` instead of `value`;
     *                  rewrite to value so the executor can fopen() it)
     *   - binary     → string (filesystem path from body.file.src)
     */
    protected function normalizeBody(mixed $body): mixed
    {
        if (! is_array($body)) {
            return null;
        }

        $mode = $body['mode'] ?? null;

        if ($mode === 'raw') {
            return is_string($body['raw'] ?? null) ? $body['raw'] : '';
        }

        if ($mode === 'urlencoded' && is_array($body['urlencoded'] ?? null)) {
            return array_values(array_map(
                fn (array $row) => [
                    'key' => (string) ($row['key'] ?? ''),
                    'value' => (string) ($row['value'] ?? ''),
                    'disabled' => (bool) ($row['disabled'] ?? false),
                ],
                $body['urlencoded']
            ));
        }

        if ($mode === 'formdata' && is_array($body['formdata'] ?? null)) {
            return array_values(array_map(
                function (array $row): array {
                    $type = (string) ($row['type'] ?? 'text');
                    $rawValue = $type === 'file'
                        ? ($row['src'] ?? $row['value'] ?? '')
                        : ($row['value'] ?? '');
                    // Postman sometimes stores `src` as an array (multi-file
                    // selector) — fall back to the first entry to keep the
                    // single-file executor contract intact.
                    if (is_array($rawValue)) {
                        $rawValue = $rawValue[0] ?? '';
                    }
                    $out = [
                        'key' => (string) ($row['key'] ?? ''),
                        'value' => is_scalar($rawValue) ? (string) $rawValue : '',
                        'type' => $type === 'file' ? 'file' : 'text',
                        'disabled' => (bool) ($row['disabled'] ?? false),
                    ];
                    if (isset($row['filename']) && $row['filename'] !== '') {
                        $out['filename'] = (string) $row['filename'];
                    }
                    return $out;
                },
                $body['formdata']
            ));
        }

        if ($mode === 'file') {
            $file = $body['file'] ?? null;
            if (is_array($file) && isset($file['src']) && is_string($file['src'])) {
                return $file['src'];
            }
            return '';
        }

        // Unknown / legacy modes — preserve previous fallback behaviour.
        return $body['raw'] ?? $body['formdata'] ?? $body['urlencoded'] ?? null;
    }

    /**
     * Stable id resolution:
     *   1. _postman_id when present (the canonical Postman identifier)
     *   2. otherwise, sha1 of (kind | path | index) — deterministic across
     *      parser runs as long as the collection structure is unchanged
     */
    protected function itemId(array $item, string $kind, string $signature, int $index): string
    {
        $explicit = $item['_postman_id'] ?? null;
        if (is_string($explicit) && $explicit !== '') {
            return $explicit;
        }
        return substr(sha1($kind . '|' . $signature . '|' . $index), 0, 16);
    }
}
