<?php

namespace HazemHammad\PostmanClone\Services\Github;

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Services\Sharing\CurlRenderer;
use HazemHammad\PostmanClone\Support\SecretMasker;

/**
 * Composes the markdown body for a GitHub issue created from a request.
 *
 * v0.5.3 enriches the body so any teammate can reproduce the failure from a
 * single GitHub issue: resolved curl (masked), full response headers, a
 * response body excerpt, timing, environment, a stable permalink to the
 * stored Run, and the package + git version triple.
 *
 * Section headers are stable (e.g. `## Request`, `## Response`,
 * `## Environment`, `## Reproduce`) so downstream scripts can grep them
 * across issues without parsing the whole markdown.
 *
 * The composed body is hard-capped below GitHub's 65535-char issue body
 * limit; if the response excerpt would push past the cap we truncate it
 * (response body first — it's the noisiest section) and append a "see
 * permalink" link.
 */
class IssueBodyComposer
{
    /** GitHub's hard limit on issue body length. */
    public const GITHUB_BODY_LIMIT = 65535;

    /** Response body excerpt cap (≤ 2 KB per spec). */
    public const RESPONSE_EXCERPT_MAX_BYTES = 2048;

    /** Default package version when InstalledVersions isn't usable. */
    public const PACKAGE_VERSION_FALLBACK = '0.5.0-dev';

    public function __construct(private ?CurlRenderer $curlRenderer = null)
    {
        $this->curlRenderer ??= new CurlRenderer();
    }

    /**
     * @param  array{
     *   user_body:string,
     *   collection_name:string,
     *   request_path:string,
     *   method:string,
     *   url_raw:string,
     *   url_resolved:string,
     *   env_id:?string,
     *   branch:?string,
     *   last_run:?array{status:?int,error_kind:?string,message:?string,timing_ms:?int},
     *   filer_login:string,
     *   run?:?Run,
     *   secrets?:array<int,string>,
     *   permalink_url?:?string,
     *   version?:?string,
     *   commit_sha?:?string,
     * }  $input
     */
    public function compose(array $input): string
    {
        /** @var array<int,string> $secrets */
        $secrets = isset($input['secrets'])
            ? array_values(array_filter($input['secrets'], 'is_string'))
            : [];
        $run = $input['run'] ?? null;
        $permalink = $input['permalink_url'] ?? null;
        $version = $input['version'] ?? self::PACKAGE_VERSION_FALLBACK;
        $commitSha = $input['commit_sha'] ?? null;

        $sections = [];
        $sections[] = trim($input['user_body']);
        $sections[] = '---';

        // ## Request — always present. Stable header for grep.
        $sections[] = $this->requestSection($input);

        // ## Response — only when we have a stored Run.
        if ($run instanceof Run) {
            $sections[] = $this->responseSection($run, $secrets);
        } elseif ($input['last_run'] !== null) {
            // Fall back to the slim last_run summary (v0.1 shape).
            $sections[] = $this->lastRunFallbackSection($input['last_run']);
        }

        // ## Environment — env id + branch + commit + package version.
        $sections[] = $this->environmentSection(
            envId: $input['env_id'],
            branch: $input['branch'],
            commitSha: $commitSha,
            version: $version,
        );

        // ## Reproduce — curl + permalink (only when we have a stored Run).
        if ($run instanceof Run) {
            $sections[] = $this->reproduceSection($run, $permalink, $secrets);
        } elseif ($permalink !== null && $permalink !== '') {
            $sections[] = "## Reproduce\n\n- **Permalink:** {$permalink}";
        }

        $sections[] = '---';
        $sections[] = "> Filed via Postman Clone by @{$input['filer_login']}";

        $body = implode("\n\n", array_filter($sections, fn (string $s): bool => $s !== ''));

        // Final secret mask sweep — defence in depth. The individual section
        // builders already mask, but a stray copy of the secret in user_body
        // or elsewhere gets caught here.
        if ($secrets !== []) {
            $body = SecretMasker::mask($body, $secrets);
        }

        return $this->enforceBodyLimit($body, $permalink);
    }

    /**
     * @param  array{
     *   collection_name:string,
     *   request_path:string,
     *   method:string,
     *   url_raw:string,
     *   url_resolved:string,
     * } $input
     */
    private function requestSection(array $input): string
    {
        $lines = [];
        $lines[] = '## Request';
        $lines[] = '';
        $lines[] = "- **Collection:** {$input['collection_name']}";
        $lines[] = "- **Path:** {$input['request_path']}";
        $lines[] = "- **Method + URL:** {$input['method']} `{$input['url_raw']}`";
        $lines[] = "- **Resolved URL:** {$input['url_resolved']}";

        return implode("\n", $lines);
    }

    /**
     * @param array<int,string> $secrets
     */
    private function responseSection(Run $run, array $secrets): string
    {
        $lines = [];
        $lines[] = '## Response';
        $lines[] = '';

        $statusPart = $run->response_status ?? ($run->error_kind ?? '?');
        $timing = $run->timing_ms !== null ? " ({$run->timing_ms} ms)" : '';
        $errMsg = $run->error_message !== null && $run->error_message !== ''
            ? ' — ' . SecretMasker::mask($run->error_message, $secrets)
            : '';
        $lines[] = "- **Status:** {$statusPart}{$timing}{$errMsg}";
        if ($run->response_size_bytes !== null) {
            $lines[] = "- **Size:** {$run->response_size_bytes} bytes"
                . ($run->response_body_truncated ? ' (truncated at capture)' : '');
        }

        // Headers — markdown table. One row per header. Each value masked.
        $headers = is_array($run->response_headers_json) ? $run->response_headers_json : [];
        if ($headers !== []) {
            $lines[] = '';
            $lines[] = '### Headers';
            $lines[] = '';
            $lines[] = '| Header | Value |';
            $lines[] = '| --- | --- |';
            foreach ($headers as $name => $value) {
                $rendered = $this->flattenHeaderValue($value);
                $masked = SecretMasker::mask($rendered, $secrets);
                // Escape pipes inside cell values so the table doesn't break.
                $cellName = str_replace('|', '\\|', (string) $name);
                $cellValue = str_replace('|', '\\|', $masked);
                $lines[] = "| {$cellName} | {$cellValue} |";
            }
        }

        // Body excerpt — collapsed <details>, ≤2 KB.
        if ($run->response_body !== null && $run->response_body !== '') {
            $excerpt = $this->truncateBytes($run->response_body, self::RESPONSE_EXCERPT_MAX_BYTES);
            $masked = SecretMasker::mask($excerpt['text'], $secrets);
            $lines[] = '';
            $lines[] = '<details><summary>Response body excerpt</summary>';
            $lines[] = '';
            $lines[] = '```';
            $lines[] = $masked;
            if ($excerpt['truncated']) {
                $lines[] = "... (truncated at {$excerpt['cap']} bytes)";
            }
            $lines[] = '```';
            $lines[] = '';
            $lines[] = '</details>';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array{status:?int,error_kind:?string,message:?string,timing_ms:?int} $lastRun
     */
    private function lastRunFallbackSection(array $lastRun): string
    {
        $statusPart = $lastRun['status'] ?? ($lastRun['error_kind'] ?? '?');
        $msgPart = isset($lastRun['message']) && $lastRun['message'] !== '' ? ' ' . $lastRun['message'] : '';
        $timing = isset($lastRun['timing_ms']) ? " ({$lastRun['timing_ms']} ms)" : '';

        return "## Response\n\n- **Last response:** {$statusPart}{$timing}{$msgPart}";
    }

    private function environmentSection(
        ?string $envId,
        ?string $branch,
        ?string $commitSha,
        ?string $version,
    ): string {
        $lines = [];
        $lines[] = '## Environment';
        $lines[] = '';
        if ($envId !== null && $envId !== '') {
            $lines[] = "- **Active env:** `{$envId}`";
        }
        if ($branch !== null && $branch !== '') {
            $lines[] = "- **Branch:** `{$branch}`";
        }
        if ($commitSha !== null && $commitSha !== '') {
            $lines[] = "- **Commit:** `{$commitSha}`";
        }
        if ($version !== null && $version !== '') {
            $lines[] = "- **postman-clone:** `{$version}`";
        }

        // No env keys at all — skip the section entirely so we don't emit
        // an empty header.
        if (count($lines) === 2) {
            return '';
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<int,string> $secrets
     */
    private function reproduceSection(Run $run, ?string $permalink, array $secrets): string
    {
        $lines = [];
        $lines[] = '## Reproduce';
        $lines[] = '';
        if ($permalink !== null && $permalink !== '') {
            $lines[] = "- **Permalink:** {$permalink}";
            $lines[] = '';
        }

        $curl = $this->curlRenderer?->renderFromRun($run, false) ?? '';
        if ($secrets !== []) {
            $curl = SecretMasker::mask($curl, $secrets);
        }
        $lines[] = '```bash';
        $lines[] = $curl;
        $lines[] = '```';

        return implode("\n", $lines);
    }

    /**
     * Flatten a header value (which may be a string, a list, or a structured
     * shape from the executor) to a single-line string for the markdown cell.
     */
    private function flattenHeaderValue(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $v) {
                $parts[] = is_string($v) ? $v : (string) json_encode($v);
            }
            return implode(', ', $parts);
        }
        return (string) json_encode($value);
    }

    /**
     * Byte-accurate truncation that respects UTF-8 boundaries: we trim back
     * to the last valid sequence so the resulting string never contains a
     * mojibake replacement char inside the code fence.
     *
     * @return array{text:string,truncated:bool,cap:int}
     */
    private function truncateBytes(string $input, int $cap): array
    {
        if (strlen($input) <= $cap) {
            return ['text' => $input, 'truncated' => false, 'cap' => $cap];
        }
        $sliced = substr($input, 0, $cap);
        // Drop any partial multibyte sequence at the tail.
        $sliced = (string) preg_replace('/[\x80-\xBF]+$/', '', $sliced);
        // If the tail is a lead byte without continuation, drop it too.
        $sliced = (string) preg_replace('/[\xC0-\xFD]$/', '', $sliced);

        return ['text' => $sliced, 'truncated' => true, 'cap' => $cap];
    }

    /**
     * Hard-cap the body at GitHub's 65535-char limit. If we're over, slice
     * off the response-body excerpt section first (noisiest content) and
     * replace it with a "see permalink" pointer. As a last resort, truncate
     * the whole body and append the pointer.
     */
    private function enforceBodyLimit(string $body, ?string $permalink): string
    {
        if (strlen($body) <= self::GITHUB_BODY_LIMIT) {
            return $body;
        }

        $pointer = $permalink !== null && $permalink !== ''
            ? "\n\n_See full response at permalink: {$permalink}_"
            : "\n\n_Response excerpt truncated — see linked Run record for full payload._";

        // Strip the <details> response excerpt block first, since it's the
        // single largest section.
        $stripped = (string) preg_replace(
            '/<details><summary>Response body excerpt<\/summary>.*?<\/details>/s',
            '_Response body excerpt omitted (body too large)._',
            $body,
            1,
        );

        if (strlen($stripped) + strlen($pointer) <= self::GITHUB_BODY_LIMIT) {
            return $stripped . $pointer;
        }

        // Last resort: hard truncate.
        $room = self::GITHUB_BODY_LIMIT - strlen($pointer);
        if ($room < 0) {
            $room = self::GITHUB_BODY_LIMIT;
            $pointer = '';
        }
        return substr($stripped, 0, $room) . $pointer;
    }
}
