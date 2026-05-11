<?php

namespace HazemHammad\PostmanClone\Services\Sharing;

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Support\SecretMasker;

/**
 * Server-side curl renderer used by the SPA "Copy as cURL" button and the
 * GitHub issue body composer (v0.5.3). Output is multi-line with `\\`
 * continuation, shell-safe single-quoted, and one `-H` per header for
 * readability. Secret-masking is opt-in via $includeSecrets so the same
 * renderer can feed both clipboard ("mask secrets, recommended") and the
 * "copy with secrets" toggle.
 */
class CurlRenderer
{
    /**
     * Render curl from a fully-described request draft.
     *
     * @param array<int, array{key: string, value?: ?string, disabled?: bool}> $headers
     * @param array<int, array{key: string, value?: ?string, disabled?: bool}> $params
     * @param array<int, string> $secrets
     */
    public function renderFromArray(
        string $method,
        string $url,
        array $headers = [],
        array $params = [],
        ?string $bodyMode = null,
        mixed $body = null,
        ?array $auth = null,
        array $secrets = [],
        bool $includeSecrets = false,
    ): string {
        $lines = [];
        $methodUpper = strtoupper($method);
        $finalUrl = $this->appendQueryParams($url, $params);
        $lines[] = "curl -X {$methodUpper} " . $this->q($finalUrl);

        // Auth — emit Authorization/-u/etc. before user headers so the curl
        // reads top-to-bottom in the same order as the Postman editor.
        foreach ($this->authLines($auth) as $line) {
            $lines[] = '  ' . $line;
        }

        foreach ($headers as $h) {
            if (!empty($h['disabled'])) {
                continue;
            }
            $key = $h['key'];
            if ($key === '') {
                continue;
            }
            $value = (string) ($h['value'] ?? '');
            $lines[] = '  -H ' . $this->q("{$key}: {$value}");
        }

        foreach ($this->bodyLines($bodyMode, $body) as $line) {
            $lines[] = '  ' . $line;
        }

        $rendered = implode(" \\\n", $lines);

        if (!$includeSecrets && $secrets !== []) {
            $rendered = SecretMasker::mask($rendered, $secrets);
        }

        return $rendered;
    }

    /**
     * Render curl from a stored Run record. The Run's `request_payload_json`
     * is the canonical source — already secret-masked at persistence time, so
     * `includeSecrets` is mostly cosmetic here: the renderer never sees the
     * original values, just the persisted (masked) ones.
     */
    public function renderFromRun(Run $run, bool $includeSecrets = false): string
    {
        $payload = $run->request_payload_json ?? [];

        /** @var array<int, array{key: string, value?: ?string, disabled?: bool}> $headers */
        $headers = is_array($payload['headers'] ?? null) ? $payload['headers'] : [];
        /** @var array<int, array{key: string, value?: ?string, disabled?: bool}> $params */
        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];
        /** @var array<string, mixed>|null $auth */
        $auth = is_array($payload['auth'] ?? null) ? $payload['auth'] : null;

        return $this->renderFromArray(
            method: $run->method,
            // url_raw preserves any `{{var}}` tokens; url_resolved has them
            // expanded (and secret-masked). The resolved URL is what makes a
            // copy-pasteable curl actually run, so use it.
            url: $run->url_resolved !== '' ? $run->url_resolved : $run->url_raw,
            headers: $headers,
            // Params are already baked into url_resolved via the executor; we
            // don't re-append them here (would duplicate query keys).
            params: [],
            bodyMode: isset($payload['body_mode']) && is_string($payload['body_mode']) ? $payload['body_mode'] : null,
            body: $payload['body'] ?? null,
            auth: $auth,
            secrets: [],
            includeSecrets: $includeSecrets,
        );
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
            $pairs[] = rawurlencode($p['key']) . '=' . rawurlencode((string) ($p['value'] ?? ''));
        }
        $sep = str_contains($url, '?') ? '&' : '?';
        return $url . $sep . implode('&', $pairs);
    }

    /**
     * @param array<string, mixed>|null $auth
     * @return array<int, string>
     */
    private function authLines(?array $auth): array
    {
        if ($auth === null) {
            return [];
        }
        $type = isset($auth['type']) && is_string($auth['type']) ? $auth['type'] : 'none';

        switch ($type) {
            case 'bearer':
                $token = (string) ($auth['token'] ?? '');
                return ['-H ' . $this->q("Authorization: Bearer {$token}")];

            case 'basic':
                $user = (string) ($auth['username'] ?? '');
                $pass = (string) ($auth['password'] ?? '');
                return ['-u ' . $this->q("{$user}:{$pass}")];

            case 'api_key':
                $in = isset($auth['in']) && is_string($auth['in']) ? $auth['in'] : 'header';
                $key = (string) ($auth['key'] ?? '');
                $value = (string) ($auth['value'] ?? '');
                if ($key === '') {
                    return [];
                }
                if ($in === 'query') {
                    // Query api_key has already been folded into the URL by
                    // the executor for a stored Run, but for ad-hoc draft
                    // renders we leave a comment so the user can adapt.
                    return ['# api_key in query — append to URL: ' . $key . '=' . $value];
                }
                return ['-H ' . $this->q("{$key}: {$value}")];

            case 'oauth2_client_credentials':
                // OAuth2 client-credentials is a runtime fetch — there's no
                // static curl arg for it. Emit a comment so the user knows
                // where to plug a token in by hand.
                $tokenUrl = (string) ($auth['token_url'] ?? '');
                $clientId = (string) ($auth['client_id'] ?? '');
                return [
                    '# oauth2_client_credentials — fetch a token from: ' . ($tokenUrl !== '' ? $tokenUrl : '<token_url>'),
                    '# then add: -H ' . $this->q('Authorization: Bearer <access_token>') . ($clientId !== '' ? "   (client_id={$clientId})" : ''),
                ];

            case 'none':
            default:
                return [];
        }
    }

    /**
     * @return array<int, string>
     */
    private function bodyLines(?string $bodyMode, mixed $body): array
    {
        if ($bodyMode === null || $body === null) {
            return [];
        }

        switch ($bodyMode) {
            case 'raw':
                $str = is_string($body) ? $body : (string) json_encode($body);
                return ['--data ' . $this->q($str)];

            case 'urlencoded':
                if (is_string($body)) {
                    return ['--data ' . $this->q($body)];
                }
                if (!is_array($body)) {
                    return [];
                }
                $pairs = [];
                foreach ($body as $row) {
                    if (!is_array($row) || !empty($row['disabled']) || ($row['key'] ?? '') === '') {
                        continue;
                    }
                    $pairs[] = rawurlencode((string) $row['key'])
                        . '=' . rawurlencode((string) ($row['value'] ?? ''));
                }
                return $pairs === [] ? [] : ['--data ' . $this->q(implode('&', $pairs))];

            case 'form-data':
                if (!is_array($body)) {
                    return [];
                }
                $out = [];
                foreach ($body as $row) {
                    if (!is_array($row) || !empty($row['disabled']) || ($row['key'] ?? '') === '') {
                        continue;
                    }
                    $key = (string) $row['key'];
                    $value = (string) ($row['value'] ?? '');
                    $type = isset($row['type']) && is_string($row['type']) ? $row['type'] : 'text';
                    if ($type === 'file') {
                        $out[] = '-F ' . $this->q("{$key}=@{$value}");
                    } else {
                        $out[] = '-F ' . $this->q("{$key}={$value}");
                    }
                }
                return $out;

            case 'binary':
                $path = is_string($body) ? $body : '';
                if ($path === '') {
                    return [];
                }
                return ['--data-binary ' . $this->q('@' . $path)];

            default:
                return [];
        }
    }

    /**
     * POSIX-shell single-quote: wrap in single quotes; escape embedded single
     * quotes via the close-escape-reopen idiom (`'\''`).
     */
    private function q(string $s): string
    {
        if ($s === '') {
            return "''";
        }
        return "'" . str_replace("'", "'\\''", $s) . "'";
    }
}
