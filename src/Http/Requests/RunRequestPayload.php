<?php

namespace HazemHammad\PostmanClone\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RunRequestPayload extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'method' => ['required', 'string', 'in:GET,POST,PUT,PATCH,DELETE,HEAD,OPTIONS'],
            'url' => ['required', 'string'],
            'headers' => ['array'],
            'headers.*.key' => ['required_with:headers', 'string'],
            'headers.*.value' => ['present', 'string'],
            'headers.*.disabled' => ['nullable', 'boolean'],
            'params' => ['array'],
            'params.*.key' => ['required_with:params', 'string'],
            'params.*.value' => ['present', 'string'],
            'params.*.disabled' => ['nullable', 'boolean'],
            'body_mode' => ['nullable', 'string', 'in:raw,urlencoded,form-data,binary'],
            'body' => ['nullable'],
            // Auth scheme is a tagged union — only `type` is universally
            // required. Per-scheme fields (token, username/password, key/value,
            // token_url, etc.) are accepted as free-form strings; the
            // applier and OAuth2 fetcher tolerate empty / missing fields
            // gracefully (best-effort over hard validation, in keeping with
            // the rest of the executor contract).
            'auth' => ['nullable', 'array'],
            'auth.type' => ['required_with:auth', 'string', 'in:none,bearer,basic,api_key,oauth2_client_credentials'],
            'auth.token' => ['nullable', 'string'],
            'auth.username' => ['nullable', 'string'],
            'auth.password' => ['nullable', 'string'],
            'auth.in' => ['nullable', 'string', 'in:header,query'],
            'auth.key' => ['nullable', 'string'],
            'auth.value' => ['nullable', 'string'],
            'auth.token_url' => ['nullable', 'string'],
            'auth.client_id' => ['nullable', 'string'],
            'auth.client_secret' => ['nullable', 'string'],
            'auth.scope' => ['nullable', 'string'],
            'environment_id' => ['nullable', 'string'],
            'collection_id' => ['nullable', 'string'],
            'request_id' => ['nullable', 'string'],
            'request_name' => ['nullable', 'string'],
            // Declarative assertions evaluated server-side after the
            // request completes. Free-form `expected` so callers can pass
            // any scalar / array / object — the evaluator coerces and
            // compares according to operator semantics.
            'assertions' => ['nullable', 'array'],
            'assertions.*.id' => ['nullable', 'string'],
            'assertions.*.matcher' => ['required_with:assertions', 'string'],
            'assertions.*.operator' => ['nullable', 'string'],
            'assertions.*.expected' => ['nullable'],
            'assertions.*.target_meta' => ['nullable', 'array'],
        ];
    }
}
