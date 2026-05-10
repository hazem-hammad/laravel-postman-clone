<?php

namespace HazemHammad\PostmanClone\Services\Auth;

/**
 * Synthesizes auth-derived headers / query params from a typed scheme dict
 * and merges them with the caller's existing rows. The contract is
 * deliberately narrow: this service neither talks to the network nor
 * manages tokens — that's `OAuth2TokenCache`'s job. The OAuth2 flow funnels
 * through `apply` as a plain Bearer once a token has been acquired.
 *
 * User-set values always win: a row with the same key already in
 * `existingHeaders` (case-insensitive) or `existingParams` (case-sensitive,
 * matching how URL query params behave) suppresses the synthesized one.
 */
class AuthSchemeApplier
{
    /**
     * @param array<int, array{key: string, value: string}> $existingHeaders
     * @param array<int, array{key: string, value: string}> $existingParams
     * @param array{type: string, ...} $scheme
     * @return array{headers: array<int, array{key: string, value: string}>, params: array<int, array{key: string, value: string}>}
     */
    public function apply(array $existingHeaders, array $existingParams, array $scheme): array
    {
        $headers = $existingHeaders;
        $params = $existingParams;

        $type = $scheme['type'] ?? null;
        if (! is_string($type) || $type === '' || $type === 'none') {
            return ['headers' => $headers, 'params' => $params];
        }

        switch ($type) {
            case 'bearer':
                $token = isset($scheme['token']) ? (string) $scheme['token'] : '';
                $this->addHeaderIfAbsent($headers, 'Authorization', 'Bearer ' . $token);
                break;

            case 'basic':
                $username = isset($scheme['username']) ? (string) $scheme['username'] : '';
                $password = isset($scheme['password']) ? (string) $scheme['password'] : '';
                $this->addHeaderIfAbsent(
                    $headers,
                    'Authorization',
                    'Basic ' . base64_encode($username . ':' . $password),
                );
                break;

            case 'api_key':
                $where = $scheme['in'] ?? 'header';
                $key = isset($scheme['key']) ? (string) $scheme['key'] : '';
                $value = isset($scheme['value']) ? (string) $scheme['value'] : '';
                if ($key === '') {
                    break;
                }
                if ($where === 'query') {
                    $this->addParamIfAbsent($params, $key, $value);
                } else {
                    $this->addHeaderIfAbsent($headers, $key, $value);
                }
                break;

            // 'oauth2_client_credentials' is funneled through `RequestExecutor`
            // which fetches the access token first then re-enters this applier
            // with `['type' => 'bearer', 'token' => $accessToken]`. No
            // network here; nothing to do for the raw scheme.
            default:
                // Unknown scheme types are ignored — keep apply() total so
                // the executor can call it unconditionally.
                break;
        }

        return ['headers' => $headers, 'params' => $params];
    }

    /**
     * @param array<int, array{key: string, value: string}> $headers
     */
    private function addHeaderIfAbsent(array &$headers, string $key, string $value): void
    {
        foreach ($headers as $row) {
            if (strcasecmp($row['key'], $key) === 0) {
                return;
            }
        }
        $headers[] = ['key' => $key, 'value' => $value];
    }

    /**
     * @param array<int, array{key: string, value: string}> $params
     */
    private function addParamIfAbsent(array &$params, string $key, string $value): void
    {
        foreach ($params as $row) {
            if ($row['key'] === $key) {
                return;
            }
        }
        $params[] = ['key' => $key, 'value' => $value];
    }
}
