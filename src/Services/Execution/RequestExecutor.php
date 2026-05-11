<?php

namespace HazemHammad\PostmanClone\Services\Execution;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\MultipartStream;
use GuzzleHttp\Psr7\Request;
use HazemHammad\PostmanClone\Services\Assertions\AssertionDefinition;
use HazemHammad\PostmanClone\Services\Assertions\AssertionEvaluator;
use HazemHammad\PostmanClone\Services\Auth\AuthSchemeApplier;
use HazemHammad\PostmanClone\Services\Auth\OAuth2TokenCache;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

class RequestExecutor
{
    private readonly AuthSchemeApplier $authApplier;

    /**
     * @param array{
     *   timeout_seconds:int|float,
     *   response_body_cap_mb:int|float,
     *   follow_redirects:bool,
     *   max_redirects:int,
     *   verify_tls:bool,
     *   max_streamed_body_mb?:int|float
     * } $config
     */
    public function __construct(
        private readonly Client $client,
        private readonly array $config,
        private readonly ?OAuth2TokenCache $oauthCache = null,
    ) {
        $this->authApplier = new AuthSchemeApplier();
    }

    /**
     * @param array{
     *   method:string,
     *   url:string,
     *   headers:array<int, array{key:string,value:string,disabled?:bool}>,
     *   params:array<int, array{key:string,value:string,disabled?:bool}>,
     *   body_mode:?string,
     *   body:mixed,
     *   auth?:?array<string, mixed>,
     *   assertions?:array<int, array<string, mixed>>
     * } $req
     */
    public function execute(array $req): ResultDto
    {
        $assertionRows = $req['assertions'] ?? [];
        // Apply the auth scheme BEFORE building the URL — api_key with
        // in='query' lands in params and must be picked up by buildUrl().
        $auth = $req['auth'] ?? null;
        $activeHeaders = $req['headers'];
        $activeParams = $req['params'];
        $oauthCacheKey = null;

        if (is_array($auth) && isset($auth['type'])) {
            if ($auth['type'] === 'oauth2_client_credentials') {
                $oauthCacheKey = $this->oauthCacheKey($auth);
                $token = $this->fetchOAuthToken($auth, $oauthCacheKey);
                $applied = $this->authApplier->apply(
                    $this->stripDisabledFlags($activeHeaders),
                    $this->stripDisabledFlags($activeParams),
                    ['type' => 'bearer', 'token' => $token],
                );
            } else {
                $applied = $this->authApplier->apply(
                    $this->stripDisabledFlags($activeHeaders),
                    $this->stripDisabledFlags($activeParams),
                    $auth,
                );
            }
            $activeHeaders = $applied['headers'];
            $activeParams = $applied['params'];
        }

        $cap = (int) ($this->config['response_body_cap_mb'] * 1024 * 1024);
        $start = microtime(true);

        $sendOnce = function (array $hdrRows, array $paramRows) use ($req) {
            $url = $this->buildUrl($req['url'], $paramRows);
            $headers = $this->buildHeaders($hdrRows);
            [$body, $bodyHeaders] = $this->assembleBody($req['body_mode'], $req['body']);
            foreach ($bodyHeaders as $name => $value) {
                if (! $this->hasHeader($headers, $name)) {
                    $headers[$name] = $value;
                }
            }
            return [$url, $headers, $body];
        };

        [$url, $headers, $body] = $sendOnce($activeHeaders, $activeParams);
        // Body-derived headers (e.g. auto Content-Type for JSON, multipart
        // boundary, binary octet-stream) only apply when the caller hasn't
        // already declared the same header — case insensitive. User-set
        // headers always win.
        $request = new Request($req['method'], $url, $headers, $body);

        try {
            $response = $this->client->send($request, [
                'timeout' => $this->config['timeout_seconds'],
                'allow_redirects' => $this->config['follow_redirects']
                    ? ['max' => $this->config['max_redirects'], 'strict' => false, 'referer' => false]
                    : false,
                'verify' => $this->config['verify_tls'],
                'http_errors' => false,
            ]);

            // OAuth2 401-refresh-retry: a stale cached token is the most
            // common cause of an unexpected 401, and the cure is one extra
            // round-trip. We retry exactly once. If the upstream rejects
            // the fresh token too, the caller sees the second 401 with no
            // further attempts.
            if (
                $response->getStatusCode() === 401
                && $oauthCacheKey !== null
                && $this->oauthCache !== null
                && is_array($auth)
            ) {
                $this->oauthCache->forceExpire($oauthCacheKey);
                $token = $this->fetchOAuthToken($auth, $oauthCacheKey);
                $reapplied = $this->authApplier->apply(
                    $this->stripDisabledFlags($req['headers']),
                    $this->stripDisabledFlags($req['params']),
                    ['type' => 'bearer', 'token' => $token],
                );
                [$url, $headers, $body] = $sendOnce($reapplied['headers'], $reapplied['params']);
                $request = new Request($req['method'], $url, $headers, $body);
                $response = $this->client->send($request, [
                    'timeout' => $this->config['timeout_seconds'],
                    'allow_redirects' => $this->config['follow_redirects']
                        ? ['max' => $this->config['max_redirects'], 'strict' => false, 'referer' => false]
                        : false,
                    'verify' => $this->config['verify_tls'],
                    'http_errors' => false,
                ]);
            }
        } catch (ConnectException $e) {
            $msg = $e->getMessage();
            $kind = 'network';
            if (stripos($msg, 'timed out') !== false || stripos($msg, 'timeout') !== false) {
                $kind = 'timeout';
            } elseif (stripos($msg, 'name or service') !== false || stripos($msg, 'getaddrinfo') !== false) {
                $kind = 'dns';
            } elseif (stripos($msg, 'ssl') !== false || stripos($msg, 'certificate') !== false) {
                $kind = 'tls';
            }
            return $this->attachEvaluation(
                ResultDto::networkError($kind, $msg, (int) ((microtime(true) - $start) * 1000)),
                $assertionRows,
            );
        } catch (RequestException $e) {
            return $this->attachEvaluation(
                ResultDto::networkError(
                    'unknown',
                    $e->getMessage(),
                    (int) ((microtime(true) - $start) * 1000)
                ),
                $assertionRows,
            );
        }

        return $this->attachEvaluation(
            $this->buildResult($response, $cap, (int) ((microtime(true) - $start) * 1000)),
            $assertionRows,
        );
    }

    /**
     * Evaluate the assertion rows against the built ResultDto and attach
     * the EvaluationResult. When no assertions are provided, leaves
     * `evaluation` as null so the response payload's `evaluation` field
     * comes through as `null` (telling the SPA there's nothing to render).
     *
     * @param array<int, array<string, mixed>> $assertionRows
     */
    protected function attachEvaluation(ResultDto $result, array $assertionRows): ResultDto
    {
        if ($assertionRows === []) {
            return $result;
        }

        $defs = array_map(
            fn (array $row): AssertionDefinition => AssertionDefinition::fromArray($row),
            $assertionRows,
        );

        $evaluation = app(AssertionEvaluator::class)->evaluate($result, $defs, $result->body ?? '');

        return $result->withEvaluation($evaluation);
    }

    /**
     * @param array<int, array{key:string,value:string,disabled?:bool}> $params
     */
    protected function buildUrl(string $url, array $params): string
    {
        $active = array_filter($params, fn (array $p) => empty($p['disabled']));
        if ($active === []) {
            return $url;
        }

        $pairs = array_map(
            fn (array $p) => urlencode((string) $p['key']) . '=' . urlencode((string) $p['value']),
            $active
        );

        $separator = str_contains($url, '?') ? '&' : '?';
        return $url . $separator . implode('&', $pairs);
    }

    /**
     * @param array<int, array{key:string,value:string,disabled?:bool}> $headers
     * @return array<string, string>
     */
    protected function buildHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $h) {
            if (! empty($h['disabled'])) {
                continue;
            }
            $out[(string) $h['key']] = (string) $h['value'];
        }
        return $out;
    }

    /**
     * Returns [body, suggestedHeaders]. Suggested headers are applied by
     * execute() only when the caller hasn't already set the same header —
     * an explicit per-request Content-Type always wins.
     *
     * For raw mode: when the body parses as JSON, suggest
     * `Content-Type: application/json`. Mirrors Postman's auto-inject when
     * raw language is set to JSON, and saves the consumer from having to
     * remember to add it manually for every JSON request.
     *
     * For form-data, returns a `MultipartStream` whose boundary is baked
     * into the suggested `Content-Type`. For binary, returns an open file
     * stream and `application/octet-stream`.
     *
     * @return array{0:string|StreamInterface|null,1:array<string,string>}
     */
    protected function assembleBody(?string $mode, mixed $body): array
    {
        if ($mode === null || $body === null) {
            return [null, []];
        }
        if ($mode === 'raw') {
            $bodyStr = (string) $body;
            $suggested = [];
            if ($bodyStr !== '' && $this->looksLikeJson($bodyStr)) {
                $suggested = ['Content-Type' => 'application/json'];
            }
            return [$bodyStr, $suggested];
        }
        if ($mode === 'urlencoded' && is_array($body)) {
            /** @var array<int, array{key:string,value:string,disabled?:bool}> $body */
            $active = array_filter($body, fn (array $r) => empty($r['disabled']));
            $parts = array_map(
                fn (array $r) => urlencode((string) $r['key']) . '=' . urlencode((string) $r['value']),
                $active
            );
            return [implode('&', $parts), ['Content-Type' => 'application/x-www-form-urlencoded']];
        }
        if ($mode === 'form-data' && is_array($body)) {
            /** @var array<int, array{key:string,value:string,type?:string,filename?:string,disabled?:bool}> $body */
            return $this->assembleMultipart($body);
        }
        if ($mode === 'binary' && is_string($body)) {
            $handle = @fopen($body, 'rb');
            if ($handle === false) {
                // Fall back to an empty body rather than crashing the request —
                // controller-level validation should catch missing files first
                // but a defensive fallback keeps execute() total.
                return ['', ['Content-Type' => 'application/octet-stream']];
            }
            return [\GuzzleHttp\Psr7\Utils::streamFor($handle), ['Content-Type' => 'application/octet-stream']];
        }
        return [is_string($body) ? $body : '', []];
    }

    /**
     * Build a multipart/form-data body. Each row may be `type: 'text'`
     * (default — value is the field value) or `type: 'file'` (value is a
     * filesystem path opened in 'rb' mode). The returned `MultipartStream`
     * generates its own boundary which we surface through the suggested
     * Content-Type so the user can still override it via an explicit header.
     *
     * @param array<int, array{key:string,value:string,type?:string,filename?:string,disabled?:bool}> $rows
     * @return array{0:StreamInterface,1:array<string,string>}
     */
    protected function assembleMultipart(array $rows): array
    {
        $parts = [];
        foreach ($rows as $row) {
            if (! empty($row['disabled'])) {
                continue;
            }
            $type = $row['type'] ?? 'text';
            $part = ['name' => (string) $row['key']];
            if ($type === 'file' && is_string($row['value']) && $row['value'] !== '') {
                $handle = @fopen($row['value'], 'rb');
                if ($handle === false) {
                    // Skip file rows that can't be opened. Controller-level
                    // validation catches missing files for the SPA path; this
                    // keeps direct executor calls non-fatal.
                    continue;
                }
                $part['contents'] = $handle;
                $part['filename'] = isset($row['filename']) && $row['filename'] !== ''
                    ? (string) $row['filename']
                    : basename($row['value']);
            } else {
                $part['contents'] = (string) $row['value'];
            }
            $parts[] = $part;
        }

        $stream = new MultipartStream($parts);
        return [$stream, ['Content-Type' => 'multipart/form-data; boundary=' . $stream->getBoundary()]];
    }

    /**
     * @param array<string, string> $headers
     */
    protected function hasHeader(array $headers, string $name): bool
    {
        foreach ($headers as $key => $_value) {
            if (strcasecmp($key, $name) === 0) {
                return true;
            }
        }
        return false;
    }

    protected function looksLikeJson(string $body): bool
    {
        $trimmed = ltrim($body);
        if ($trimmed === '' || ($trimmed[0] !== '{' && $trimmed[0] !== '[')) {
            return false;
        }
        try {
            json_decode($body, associative: true, flags: JSON_THROW_ON_ERROR);
            return true;
        } catch (\JsonException) {
            return false;
        }
    }

    /**
     * Drop the `disabled` key from each row so the auth applier sees the
     * shape it expects (`{key, value}` only). Disabled rows are excluded
     * here — they're effectively absent for both the wire request and for
     * the applier's "user-set value wins" check.
     *
     * @param array<int, array{key:string,value:string,disabled?:bool}> $rows
     * @return array<int, array{key:string,value:string}>
     */
    protected function stripDisabledFlags(array $rows): array
    {
        $active = array_filter($rows, fn (array $r) => empty($r['disabled']));
        return array_values(array_map(
            fn (array $r): array => ['key' => (string) $r['key'], 'value' => (string) $r['value']],
            $active,
        ));
    }

    /**
     * Cache key for an OAuth2 client-credentials token. Hashing
     * (token_url, client_id, scope) keeps tokens isolated when the same
     * cache backs multiple distinct OAuth2 configs in a single workspace.
     *
     * @param array<string, mixed> $auth
     */
    protected function oauthCacheKey(array $auth): string
    {
        $signature = ($auth['token_url'] ?? '')
            . '|' . ($auth['client_id'] ?? '')
            . '|' . ($auth['scope'] ?? '');
        return substr(sha1((string) $signature), 0, 32);
    }

    /**
     * Fetch (or read cached) an OAuth2 client-credentials access token.
     * Reuses the executor's Guzzle client for the token request — this
     * lets tests queue both the token-fetch response and the actual
     * request response on the same MockHandler.
     *
     * @param array<string, mixed> $auth
     */
    protected function fetchOAuthToken(array $auth, string $cacheKey): string
    {
        if ($this->oauthCache === null) {
            // No cache wired in (direct executor instantiation in a test
            // that doesn't care about auth). Best-effort: return empty so
            // the resulting Bearer header is empty rather than crashing.
            return '';
        }

        $client = $this->client;
        $config = $this->config;

        return $this->oauthCache->getOrFetch($cacheKey, function () use ($auth, $client, $config): array {
            $tokenUrl = (string) ($auth['token_url'] ?? '');
            $clientId = (string) ($auth['client_id'] ?? '');
            $clientSecret = (string) ($auth['client_secret'] ?? '');
            $scope = $auth['scope'] ?? null;

            $form = ['grant_type' => 'client_credentials'];
            if (is_string($scope) && $scope !== '') {
                $form['scope'] = $scope;
            }
            $body = http_build_query($form);

            $request = new Request(
                'POST',
                $tokenUrl,
                [
                    'Authorization' => 'Basic ' . base64_encode($clientId . ':' . $clientSecret),
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Accept' => 'application/json',
                ],
                $body,
            );
            $response = $client->send($request, [
                'timeout' => $config['timeout_seconds'],
                'verify' => $config['verify_tls'],
                'http_errors' => false,
            ]);

            $decoded = json_decode((string) $response->getBody(), associative: true);
            $token = is_array($decoded) && is_string($decoded['access_token'] ?? null)
                ? (string) $decoded['access_token']
                : '';
            $expires = is_array($decoded) && isset($decoded['expires_in'])
                ? (int) $decoded['expires_in']
                : 3600;

            return ['access_token' => $token, 'expires_in' => $expires];
        });
    }

    protected function buildResult(ResponseInterface $response, int $cap, int $timingMs): ResultDto
    {
        $stream = $response->getBody();
        $maxStreamMb = (float) ($this->config['max_streamed_body_mb'] ?? 50);
        $streamCap = (int) ($maxStreamMb * 1024 * 1024);

        // Fast-path: if the upstream declared a Content-Length above the
        // in-memory cap, switch straight to disk-spill without ever
        // allocating the body into a PHP string. For unknown-length
        // responses the loop below upgrades to disk-spill on the first
        // chunk that pushes past the cap.
        $declaredLength = null;
        if ($response->hasHeader('Content-Length')) {
            $headerVal = $response->getHeaderLine('Content-Length');
            if ($headerVal !== '' && ctype_digit($headerVal)) {
                $declaredLength = (int) $headerVal;
            }
        }

        if ($declaredLength !== null && $declaredLength > $cap) {
            return $this->spillToDisk($response, $stream, $streamCap, $timingMs);
        }

        $body = '';
        $totalSize = 0;
        $truncated = false;
        $spillHandle = null;
        $spillPath = null;

        while (! $stream->eof()) {
            $chunk = $stream->read(8192);
            $chunkLen = strlen($chunk);
            if ($chunkLen === 0) {
                continue;
            }
            $totalSize += $chunkLen;

            if ($spillHandle !== null) {
                // Already spilling — append until we hit the streamed cap.
                if ($totalSize <= $streamCap) {
                    fwrite($spillHandle, $chunk);
                } else {
                    $allowed = $streamCap - ($totalSize - $chunkLen);
                    if ($allowed > 0) {
                        fwrite($spillHandle, substr($chunk, 0, $allowed));
                    }
                    $truncated = true;
                }
                continue;
            }

            // Still in the in-memory phase. Append until we'd exceed `cap`,
            // then convert what's buffered into a spill file and continue
            // writing the rest of the chunk there. This handles both the
            // "Content-Length missing" and "Content-Length lying" cases
            // without an extra allocation pass.
            if (strlen($body) + $chunkLen <= $cap) {
                $body .= $chunk;
            } else {
                $remaining = $cap - strlen($body);
                if ($remaining > 0) {
                    $body .= substr($chunk, 0, $remaining);
                }
                // Promote to disk-spill.
                [$spillHandle, $spillPath] = $this->openSpillFile();
                fwrite($spillHandle, $body);
                $tail = substr($chunk, $remaining);
                if ($tail !== '') {
                    fwrite($spillHandle, $tail);
                }
                $body = '';
            }
        }

        if ($spillHandle !== null) {
            fclose($spillHandle);
            return new ResultDto(
                status: $response->getStatusCode(),
                headers: $response->getHeaders(),
                body: null,
                bodyTruncated: $truncated,
                sizeBytes: $totalSize,
                timingMs: $timingMs,
                errorKind: null,
                errorMessage: null,
                bodyFilePath: $spillPath,
                bodyStreamed: true,
            );
        }

        return new ResultDto(
            status: $response->getStatusCode(),
            headers: $response->getHeaders(),
            body: $body,
            bodyTruncated: false,
            sizeBytes: $totalSize,
            timingMs: $timingMs,
            errorKind: null,
            errorMessage: null,
        );
    }

    /**
     * Stream the upstream body straight to disk. Used when the declared
     * `Content-Length` is already over the in-memory cap, so we can skip
     * the buffering phase entirely.
     */
    protected function spillToDisk(
        ResponseInterface $response,
        \Psr\Http\Message\StreamInterface $stream,
        int $streamCap,
        int $timingMs
    ): ResultDto {
        [$handle, $path] = $this->openSpillFile();
        $totalSize = 0;
        $truncated = false;

        while (! $stream->eof()) {
            $chunk = $stream->read(8192);
            $chunkLen = strlen($chunk);
            if ($chunkLen === 0) {
                continue;
            }
            $totalSize += $chunkLen;
            if ($totalSize <= $streamCap) {
                fwrite($handle, $chunk);
            } else {
                $allowed = $streamCap - ($totalSize - $chunkLen);
                if ($allowed > 0) {
                    fwrite($handle, substr($chunk, 0, $allowed));
                }
                $truncated = true;
            }
        }
        fclose($handle);

        return new ResultDto(
            status: $response->getStatusCode(),
            headers: $response->getHeaders(),
            body: null,
            bodyTruncated: $truncated,
            sizeBytes: $totalSize,
            timingMs: $timingMs,
            errorKind: null,
            errorMessage: null,
            bodyFilePath: $path,
            bodyStreamed: true,
        );
    }

    /**
     * Allocate a fresh spill file under `storage/postman-clone/response-bodies/`
     * and return `[$handle, $absolutePath]`. The filename embeds a uniqid
     * so concurrent executions never collide; the recorded `Run` row's id
     * isn't known yet at this layer.
     *
     * @return array{0:resource,1:string}
     */
    protected function openSpillFile(): array
    {
        $dir = \HazemHammad\PostmanClone\Support\Storage::path('response-bodies');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, recursive: true);
        }
        $path = $dir . '/' . uniqid('body_', true) . '.bin';
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new \RuntimeException("Could not open response spill file: {$path}");
        }
        return [$handle, $path];
    }
}
