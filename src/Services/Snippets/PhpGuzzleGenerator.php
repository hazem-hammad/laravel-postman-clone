<?php

namespace HazemHammad\PostmanClone\Services\Snippets;

use HazemHammad\PostmanClone\Support\SecretMasker;

/**
 * v0.5.6 — PHP Guzzle snippet. Drops into a stand-alone file that requires
 * the Composer autoloader and prints `<status> <body>` so a teammate can
 * run it end-to-end without further wiring.
 *
 * Multipart and binary modes use Guzzle's `multipart` / `body` options
 * with file streams via `Psr7\Utils::tryFopen`, matching what the
 * executor itself does — the same handler-stack code path the snippet's
 * eval-test pins.
 */
class PhpGuzzleGenerator implements SnippetGeneratorInterface
{
    public function id(): string
    {
        return 'php-guzzle';
    }

    public function label(): string
    {
        return 'PHP (Guzzle)';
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

        $lines = [];
        $lines[] = '<?php';
        $lines[] = $this->header($runId);
        $lines[] = '';
        $lines[] = "require __DIR__ . '/vendor/autoload.php';";
        $lines[] = '';
        $lines[] = 'use GuzzleHttp\\Client;';
        $lines[] = 'use GuzzleHttp\\Psr7\\Utils;';
        $lines[] = '';
        $lines[] = '$client = new Client();';
        $lines[] = '';

        // URL — emit pre-resolved with query params already folded in so
        // the snippet is verbatim copy-pasteable. We could use Guzzle's
        // `query` option, but pre-folding keeps the snippet readable for
        // teammates reviewing the bug report by eye.
        $finalUrl = $this->appendQueryParams($url, $params);

        $options = [];

        // Headers — Guzzle wants `['Key' => 'value']`. Disabled rows are
        // skipped to match what the executor would actually send.
        $headerLines = [];
        foreach ($headers as $h) {
            if (!empty($h['disabled']) || $h['key'] === '') {
                continue;
            }
            $headerLines[] = "        " . $this->phpString($h['key']) . ' => ' . $this->phpString((string) ($h['value'] ?? '')) . ',';
        }

        // Auth lines are emitted alongside headers (bearer / api_key in
        // header) or as Guzzle's `auth` option (basic). OAuth2 gets a
        // comment — same policy as `CurlRenderer`.
        [$authHeaderLines, $authOptionLines, $authNotes] = $this->authParts($auth);
        $headerLines = array_merge($authHeaderLines, $headerLines);

        if ($headerLines !== []) {
            $options[] = "    'headers' => [\n" . implode("\n", $headerLines) . "\n    ],";
        }

        foreach ($authOptionLines as $line) {
            $options[] = '    ' . $line;
        }

        // Body emission. Guzzle's `body` is fine for `raw`. For
        // `urlencoded` we hand over a string. For `form-data` we use
        // `multipart`. For `binary` we open the file as a stream.
        $bodyLines = $this->bodyOption($bodyMode, $body);
        foreach ($bodyLines as $line) {
            $options[] = '    ' . $line;
        }

        $lines[] = '$response = $client->request(' . $this->phpString($method) . ', ' . $this->phpString($finalUrl) . ', [';
        foreach ($options as $opt) {
            $lines[] = $opt;
        }
        $lines[] = ']);';
        $lines[] = '';
        $lines[] = 'echo $response->getStatusCode() . "\n";';
        $lines[] = 'echo (string) $response->getBody();';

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
                    ["        'Authorization' => 'Bearer " . $this->escapeInString($token) . "',"],
                    [],
                    [],
                ];

            case 'basic':
                $user = (string) ($auth['username'] ?? '');
                $pass = (string) ($auth['password'] ?? '');
                return [
                    [],
                    ["'auth' => [" . $this->phpString($user) . ', ' . $this->phpString($pass) . '],'],
                    [],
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
                        [],
                        ['// NOTE: api_key in query — append to URL: ' . $key . '=' . $value],
                    ];
                }
                return [
                    ['        ' . $this->phpString($key) . ' => ' . $this->phpString($value) . ','],
                    [],
                    [],
                ];

            case 'oauth2_client_credentials':
                $tokenUrl = (string) ($auth['token_url'] ?? '');
                $clientId = (string) ($auth['client_id'] ?? '');
                return [
                    [],
                    [],
                    [
                        '// NOTE: oauth2_client_credentials — fetch a token from: ' . ($tokenUrl !== '' ? $tokenUrl : '<token_url>'),
                        '// then add: \'Authorization\' => \'Bearer <access_token>\'' . ($clientId !== '' ? "   (client_id={$clientId})" : ''),
                    ],
                ];

            case 'none':
            default:
                return [[], [], []];
        }
    }

    /**
     * @return array<int, string>
     */
    private function bodyOption(?string $bodyMode, mixed $body): array
    {
        if ($bodyMode === null || $body === null) {
            return [];
        }

        switch ($bodyMode) {
            case 'raw':
                $str = is_string($body) ? $body : (string) json_encode($body);
                return ["'body' => " . $this->phpString($str) . ','];

            case 'urlencoded':
                if (is_string($body)) {
                    return ["'body' => " . $this->phpString($body) . ','];
                }
                if (!is_array($body)) {
                    return [];
                }
                $rows = [];
                foreach ($body as $r) {
                    if (!is_array($r) || !empty($r['disabled']) || ($r['key'] ?? '') === '') {
                        continue;
                    }
                    $rows[] = "        " . $this->phpString((string) $r['key']) . ' => ' . $this->phpString((string) ($r['value'] ?? '')) . ',';
                }
                if ($rows === []) {
                    return [];
                }
                return ["'form_params' => [\n" . implode("\n", $rows) . "\n    ],"];

            case 'form-data':
                if (!is_array($body)) {
                    return [];
                }
                $parts = [];
                foreach ($body as $r) {
                    if (!is_array($r) || !empty($r['disabled']) || ($r['key'] ?? '') === '') {
                        continue;
                    }
                    $key = (string) $r['key'];
                    $value = (string) ($r['value'] ?? '');
                    $type = isset($r['type']) && is_string($r['type']) ? $r['type'] : 'text';
                    if ($type === 'file') {
                        $parts[] = "        ['name' => " . $this->phpString($key) . ", 'contents' => Utils::tryFopen(" . $this->phpString($value) . ", 'r'), 'filename' => " . $this->phpString(basename($value)) . '],';
                    } else {
                        $parts[] = "        ['name' => " . $this->phpString($key) . ", 'contents' => " . $this->phpString($value) . '],';
                    }
                }
                if ($parts === []) {
                    return [];
                }
                return ["'multipart' => [\n" . implode("\n", $parts) . "\n    ],"];

            case 'binary':
                $path = is_string($body) ? $body : '';
                if ($path === '') {
                    return [];
                }
                return ["'body' => Utils::tryFopen(" . $this->phpString($path) . ", 'r'),"];

            default:
                return [];
        }
    }

    private function header(?int $runId): string
    {
        $stamp = gmdate('c');
        $runPart = $runId !== null ? " run #{$runId} —" : '';
        return "// postman-clone snippet — PHP Guzzle —{$runPart} generated at {$stamp}";
    }

    /**
     * PHP single-quoted string literal — wrap, then escape `\` and `'`.
     */
    private function phpString(string $s): string
    {
        return "'" . $this->escapeInString($s) . "'";
    }

    private function escapeInString(string $s): string
    {
        return str_replace(["\\", "'"], ["\\\\", "\\'"], $s);
    }
}
