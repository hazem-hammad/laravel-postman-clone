<?php

namespace HazemHammad\PostmanClone\Services\Snippets;

use HazemHammad\PostmanClone\Support\SecretMasker;

/**
 * v0.5.6 — `requests`-library Python snippet. Renders a top-level script
 * that prints `status_code` + `text`. Pip dep: `pip install requests`.
 *
 * Method dispatch uses `requests.<method>(...)` (lower-case verb) so the
 * generated code matches what an experienced Python user would write by
 * hand. Falls back to `requests.request('METHOD', ...)` for non-standard
 * verbs.
 */
class PythonRequestsGenerator implements SnippetGeneratorInterface
{
    private const STANDARD_VERBS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    public function id(): string
    {
        return 'python-requests';
    }

    public function label(): string
    {
        return 'Python (requests)';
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
            $headerEntries[] = '    ' . $this->pyString($h['key']) . ': ' . $this->pyString((string) ($h['value'] ?? '')) . ',';
        }
        [$authHeaderEntries, $kwarg, $authNotes] = $this->authParts($auth);
        $headerEntries = array_merge($authHeaderEntries, $headerEntries);

        $kwargs = [];
        if ($headerEntries !== []) {
            $kwargs[] = "    headers={\n" . implode("\n", array_map(fn ($l) => '    ' . $l, $headerEntries)) . "\n    },";
        }
        if ($kwarg !== null) {
            $kwargs[] = '    ' . $kwarg . ',';
        }

        [$preBodyLines, $bodyKwarg, $imports] = $this->bodyParts($bodyMode, $body);
        if ($bodyKwarg !== null) {
            $kwargs[] = '    ' . $bodyKwarg . ',';
        }

        $lines = [];
        $lines[] = $this->header($runId);
        $lines[] = 'import requests';
        foreach ($imports as $imp) {
            $lines[] = $imp;
        }
        $lines[] = '';
        foreach ($preBodyLines as $line) {
            $lines[] = $line;
        }
        if ($preBodyLines !== []) {
            $lines[] = '';
        }

        $verbCall = in_array($method, self::STANDARD_VERBS, true)
            ? 'requests.' . strtolower($method) . '(' . $this->pyString($finalUrl)
            : 'requests.request(' . $this->pyString($method) . ', ' . $this->pyString($finalUrl);

        if ($kwargs === []) {
            $lines[] = 'response = ' . $verbCall . ')';
        } else {
            $lines[] = 'response = ' . $verbCall . ',';
            foreach ($kwargs as $kw) {
                $lines[] = $kw;
            }
            $lines[] = ')';
        }

        $lines[] = '';
        $lines[] = 'print(response.status_code)';
        $lines[] = 'print(response.text)';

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
     * Returns [headerEntries, kwargLine, notes]. For Basic, we use
     * `requests.auth.HTTPBasicAuth` — the idiomatic spelling.
     *
     * @param array<string, mixed>|null $auth
     * @return array{0: array<int, string>, 1: string|null, 2: array<int, string>}
     */
    private function authParts(?array $auth): array
    {
        if ($auth === null) {
            return [[], null, []];
        }
        $type = isset($auth['type']) && is_string($auth['type']) ? $auth['type'] : 'none';

        switch ($type) {
            case 'bearer':
                $token = (string) ($auth['token'] ?? '');
                return [
                    ['    ' . $this->pyString('Authorization') . ': ' . $this->pyString('Bearer ' . $token) . ','],
                    null,
                    [],
                ];

            case 'basic':
                $user = (string) ($auth['username'] ?? '');
                $pass = (string) ($auth['password'] ?? '');
                return [
                    [],
                    'auth=(' . $this->pyString($user) . ', ' . $this->pyString($pass) . ')',
                    [],
                ];

            case 'api_key':
                $in = isset($auth['in']) && is_string($auth['in']) ? $auth['in'] : 'header';
                $key = (string) ($auth['key'] ?? '');
                $value = (string) ($auth['value'] ?? '');
                if ($key === '') {
                    return [[], null, []];
                }
                if ($in === 'query') {
                    return [
                        [],
                        null,
                        ['# NOTE: api_key in query — append to URL: ' . $key . '=' . $value],
                    ];
                }
                return [
                    ['    ' . $this->pyString($key) . ': ' . $this->pyString($value) . ','],
                    null,
                    [],
                ];

            case 'oauth2_client_credentials':
                $tokenUrl = (string) ($auth['token_url'] ?? '');
                $clientId = (string) ($auth['client_id'] ?? '');
                return [
                    [],
                    null,
                    [
                        '# NOTE: oauth2_client_credentials — fetch a token from: ' . ($tokenUrl !== '' ? $tokenUrl : '<token_url>'),
                        '# then add: \'Authorization\': \'Bearer <access_token>\'' . ($clientId !== '' ? "   (client_id={$clientId})" : ''),
                    ],
                ];

            case 'none':
            default:
                return [[], null, []];
        }
    }

    /**
     * Returns [preLines, bodyKwarg, imports].
     *
     * @return array{0: array<int, string>, 1: string|null, 2: array<int, string>}
     */
    private function bodyParts(?string $bodyMode, mixed $body): array
    {
        if ($bodyMode === null || $body === null) {
            return [[], null, []];
        }

        switch ($bodyMode) {
            case 'raw':
                $str = is_string($body) ? $body : (string) json_encode($body);
                return [[], 'data=' . $this->pyString($str), []];

            case 'urlencoded':
                if (is_string($body)) {
                    return [[], 'data=' . $this->pyString($body), []];
                }
                if (!is_array($body)) {
                    return [[], null, []];
                }
                $pairs = [];
                foreach ($body as $r) {
                    if (!is_array($r) || !empty($r['disabled']) || ($r['key'] ?? '') === '') {
                        continue;
                    }
                    $pairs[] = '    ' . $this->pyString((string) $r['key']) . ': ' . $this->pyString((string) ($r['value'] ?? '')) . ',';
                }
                if ($pairs === []) {
                    return [[], null, []];
                }
                return [[], "data={\n" . implode("\n", $pairs) . "\n}", []];

            case 'form-data':
                if (!is_array($body)) {
                    return [[], null, []];
                }
                $files = [];
                $datas = [];
                foreach ($body as $r) {
                    if (!is_array($r) || !empty($r['disabled']) || ($r['key'] ?? '') === '') {
                        continue;
                    }
                    $key = (string) $r['key'];
                    $value = (string) ($r['value'] ?? '');
                    $type = isset($r['type']) && is_string($r['type']) ? $r['type'] : 'text';
                    if ($type === 'file') {
                        $files[] = '    ' . $this->pyString($key) . ': open(' . $this->pyString($value) . ", 'rb'),";
                    } else {
                        $datas[] = '    ' . $this->pyString($key) . ': ' . $this->pyString($value) . ',';
                    }
                }
                // `requests` allows both `data=` (form fields) and `files=`
                // (multipart parts) together — it folds them into one
                // multipart body for you.
                $pieces = [];
                if ($datas !== []) {
                    $pieces[] = "data={\n" . implode("\n", $datas) . "\n}";
                }
                if ($files !== []) {
                    $pieces[] = "files={\n" . implode("\n", $files) . "\n}";
                }
                if ($pieces === []) {
                    return [[], null, []];
                }
                // Merge into a single kwarg-string so the caller emits it
                // verbatim on its own indented line. We rely on Python's
                // implicit line-continuation inside parens.
                return [[], implode(",\n    ", $pieces), []];

            case 'binary':
                $path = is_string($body) ? $body : '';
                if ($path === '') {
                    return [[], null, []];
                }
                return [
                    ['with open(' . $this->pyString($path) . ", 'rb') as fp:"],
                    'data=fp.read()',
                    [],
                ];

            default:
                return [[], null, []];
        }
    }

    private function header(?int $runId): string
    {
        $stamp = gmdate('c');
        $runPart = $runId !== null ? " run #{$runId} —" : '';
        return "# postman-clone snippet — Python requests —{$runPart} generated at {$stamp}";
    }

    /**
     * Python single-quoted string literal — escape `\`, `'`, and newlines.
     */
    private function pyString(string $s): string
    {
        $escaped = str_replace(
            ["\\", "'", "\n", "\r", "\t"],
            ["\\\\", "\\'", "\\n", "\\r", "\\t"],
            $s,
        );
        return "'" . $escaped . "'";
    }
}
