<?php

namespace HazemHammad\PostmanClone\Services\Snippets;

use HazemHammad\PostmanClone\Support\SecretMasker;

/**
 * v0.5.6 — Node 18+ / browser `fetch()` snippet. Uses native `fetch`,
 * `FormData`, and `URLSearchParams` so the output runs in any modern JS
 * runtime without an http dep.
 *
 * For `form-data`, file rows reference `fs.createReadStream(...)` — Node
 * only; the snippet emits a one-line `import` so a teammate sees they
 * need Node 18+ rather than puzzling over a `ReferenceError`.
 */
class JsFetchGenerator implements SnippetGeneratorInterface
{
    public function id(): string
    {
        return 'js-fetch';
    }

    public function label(): string
    {
        return 'JavaScript (fetch)';
    }

    /**
     * @param array{
     *   method: string,
     *   url: string,
     *   headers?: array<int, array{key: string, value?: ?string, disabled?: bool}>,
     *   params?: array<int, array{key: string, value?: ?string, disabled?: bool}>,
     *   body_mode?: ?string,
     *   body?: mixed,
     *   auth?: array<string, mixed>|null,
     *   run_id?: int|null,
     * } $request
     * @param array<int, string> $secrets
     */
    public function render(array $request, array $secrets, bool $includeSecrets): string
    {
        $method = strtoupper($request['method']);
        $url = $request['url'];
        $headers = $request['headers'] ?? [];
        $params = $request['params'] ?? [];
        $bodyMode = $request['body_mode'] ?? null;
        $body = $request['body'] ?? null;
        $auth = $request['auth'] ?? null;
        $runId = $request['run_id'] ?? null;

        $finalUrl = $this->appendQueryParams($url, $params);

        $headerEntries = [];
        foreach ($headers as $h) {
            if (!empty($h['disabled']) || $h['key'] === '') {
                continue;
            }
            $headerEntries[] = '  ' . $this->jsString($h['key']) . ': ' . $this->jsString((string) ($h['value'] ?? '')) . ',';
        }
        [$authHeaderEntries, $authNotes, $authPreLines] = $this->authParts($auth);
        $headerEntries = array_merge($authHeaderEntries, $headerEntries);

        [$preBodyLines, $bodyArg, $imports, $extraHeaderEntries] = $this->bodyParts($bodyMode, $body);
        $headerEntries = array_merge($headerEntries, $extraHeaderEntries);

        $lines = [];
        $lines[] = $this->header($runId);

        foreach ($imports as $imp) {
            $lines[] = $imp;
        }
        if ($imports !== []) {
            $lines[] = '';
        }

        foreach ($authPreLines as $line) {
            $lines[] = $line;
        }

        foreach ($preBodyLines as $line) {
            $lines[] = $line;
        }
        if ($preBodyLines !== [] || $authPreLines !== []) {
            $lines[] = '';
        }

        $lines[] = 'const response = await fetch(' . $this->jsString($finalUrl) . ', {';
        $lines[] = "  method: " . $this->jsString($method) . ',';
        if ($headerEntries !== []) {
            $lines[] = '  headers: {';
            foreach ($headerEntries as $entry) {
                $lines[] = '  ' . $entry;
            }
            $lines[] = '  },';
        }
        if ($bodyArg !== null) {
            $lines[] = '  body: ' . $bodyArg . ',';
        }
        $lines[] = '});';
        $lines[] = '';
        $lines[] = 'console.log(response.status);';
        $lines[] = 'console.log(await response.text());';

        foreach ($authNotes as $note) {
            $lines[] = '';
            $lines[] = $note;
        }

        $rendered = implode("\n", $lines) . "\n";

        if (!$includeSecrets && $secrets !== []) {
            $rendered = SecretMasker::mask($rendered, $secrets);
        }

        return $rendered;
    }

    /**
     * @param array<int, array{key: string, value?: ?string, disabled?: bool}> $params
     */
    private function appendQueryParams(string $url, array $params): string
    {
        $active = array_filter(
            $params,
            fn (array $p): bool => empty($p['disabled']) && $p['key'] !== '',
        );
        if ($active === []) {
            return $url;
        }
        $pairs = [];
        foreach ($active as $p) {
            $pairs[] = rawurlencode((string) $p['key']) . '=' . rawurlencode((string) ($p['value'] ?? ''));
        }
        $sep = str_contains($url, '?') ? '&' : '?';
        return $url . $sep . implode('&', $pairs);
    }

    /**
     * Returns [headerEntries, comments, preLines].
     *
     * @param array<string, mixed>|null $auth
     * @return array{0: array<int, string>, 1: array<int, string>, 2: array<int, string>}
     */
    private function authParts(?array $auth): array
    {
        if ($auth === null) {
            return [[], [], []];
        }
        $type = isset($auth['type']) && is_string($auth['type']) ? $auth['type'] : 'none';

        switch ($type) {
            case 'bearer':
                $token = (string) ($auth['token'] ?? '');
                return [
                    ["  'Authorization': " . $this->jsString('Bearer ' . $token) . ','],
                    [],
                    [],
                ];

            case 'basic':
                $user = (string) ($auth['username'] ?? '');
                $pass = (string) ($auth['password'] ?? '');
                // Pre-line emits the base64 encoder so the header value is a
                // valid Basic auth string at runtime, not a literal "user:pw".
                $pre = "const basicAuth = 'Basic ' + Buffer.from(" . $this->jsString($user . ':' . $pass) . ").toString('base64');";
                return [
                    ["  'Authorization': basicAuth,"],
                    [],
                    [$pre],
                ];

            case 'api_key':
                $in = isset($auth['in']) && is_string($auth['in']) ? $auth['in'] : 'header';
                $key = (string) ($auth['key'] ?? '');
                $value = (string) ($auth['value'] ?? '');
                if ($key === '') {
                    return [[], [], []];
                }
                if ($in === 'query') {
                    return [
                        [],
                        ['// NOTE: api_key in query — append to URL: ' . $key . '=' . $value],
                        [],
                    ];
                }
                return [
                    ['  ' . $this->jsString($key) . ': ' . $this->jsString($value) . ','],
                    [],
                    [],
                ];

            case 'oauth2_client_credentials':
                $tokenUrl = (string) ($auth['token_url'] ?? '');
                $clientId = (string) ($auth['client_id'] ?? '');
                return [
                    [],
                    [
                        '// NOTE: oauth2_client_credentials — fetch a token from: ' . ($tokenUrl !== '' ? $tokenUrl : '<token_url>'),
                        '// then add: \'Authorization\': \'Bearer <access_token>\'' . ($clientId !== '' ? "   (client_id={$clientId})" : ''),
                    ],
                    [],
                ];

            case 'none':
            default:
                return [[], [], []];
        }
    }

    /**
     * Returns [preLines, bodyArg, imports, extraHeaders].
     *
     * @return array{0: array<int, string>, 1: string|null, 2: array<int, string>, 3: array<int, string>}
     */
    private function bodyParts(?string $bodyMode, mixed $body): array
    {
        if ($bodyMode === null || $body === null) {
            return [[], null, [], []];
        }

        switch ($bodyMode) {
            case 'raw':
                $str = is_string($body) ? $body : (string) json_encode($body);
                return [[], $this->jsString($str), [], []];

            case 'urlencoded':
                if (is_string($body)) {
                    return [[], $this->jsString($body), [], []];
                }
                if (!is_array($body)) {
                    return [[], null, [], []];
                }
                $pre = ['const form = new URLSearchParams();'];
                foreach ($body as $r) {
                    if (!is_array($r) || !empty($r['disabled']) || ($r['key'] ?? '') === '') {
                        continue;
                    }
                    $pre[] = 'form.append(' . $this->jsString((string) $r['key']) . ', ' . $this->jsString((string) ($r['value'] ?? '')) . ');';
                }
                if (count($pre) === 1) {
                    return [[], null, [], []];
                }
                return [$pre, 'form', [], []];

            case 'form-data':
                if (!is_array($body)) {
                    return [[], null, [], []];
                }
                $hasFile = false;
                $pre = ['const form = new FormData();'];
                foreach ($body as $r) {
                    if (!is_array($r) || !empty($r['disabled']) || ($r['key'] ?? '') === '') {
                        continue;
                    }
                    $key = (string) $r['key'];
                    $value = (string) ($r['value'] ?? '');
                    $type = isset($r['type']) && is_string($r['type']) ? $r['type'] : 'text';
                    if ($type === 'file') {
                        $hasFile = true;
                        $pre[] = 'form.append(' . $this->jsString($key) . ', fs.createReadStream(' . $this->jsString($value) . '));';
                    } else {
                        $pre[] = 'form.append(' . $this->jsString($key) . ', ' . $this->jsString($value) . ');';
                    }
                }
                if (count($pre) === 1) {
                    return [[], null, [], []];
                }
                $imports = $hasFile ? ["import fs from 'node:fs';"] : [];
                return [$pre, 'form', $imports, []];

            case 'binary':
                $path = is_string($body) ? $body : '';
                if ($path === '') {
                    return [[], null, [], []];
                }
                return [
                    ['const fileStream = fs.createReadStream(' . $this->jsString($path) . ');'],
                    'fileStream',
                    ["import fs from 'node:fs';"],
                    [],
                ];

            default:
                return [[], null, [], []];
        }
    }

    private function header(?int $runId): string
    {
        $stamp = gmdate('c');
        $runPart = $runId !== null ? " run #{$runId} —" : '';
        return "// postman-clone snippet — JavaScript fetch —{$runPart} generated at {$stamp}";
    }

    /**
     * JS single-quoted string literal — escape `\`, `'`, and newlines so the
     * literal survives a trip through the response viewer's clipboard layer.
     */
    private function jsString(string $s): string
    {
        $escaped = str_replace(
            ["\\", "'", "\n", "\r", "\t"],
            ["\\\\", "\\'", "\\n", "\\r", "\\t"],
            $s,
        );
        return "'" . $escaped . "'";
    }
}
