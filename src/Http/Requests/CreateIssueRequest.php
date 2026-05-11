<?php

namespace HazemHammad\PostmanClone\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'collection_id' => ['required', 'string'],
            'request_id' => ['required', 'string'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'assignee' => ['nullable', 'string'],
            'idempotency_key' => ['required', 'string', 'max:64'],
            'context' => ['array'],
            'context.collection_name' => ['nullable', 'string'],
            'context.request_path' => ['nullable', 'string'],
            'context.method' => ['nullable', 'string'],
            'context.url_raw' => ['nullable', 'string'],
            'context.url_resolved' => ['nullable', 'string'],
            'context.env_id' => ['nullable', 'string'],
            'context.branch' => ['nullable', 'string'],
            'context.last_run' => ['nullable', 'array'],
            // v0.5.3 — optional pointer to a stored Run so the composer can
            // include the resolved curl, response headers, body excerpt, and
            // permalink. Falls back gracefully to the v0.1 `last_run` summary.
            'context.run_id' => ['nullable', 'integer'],
            'context.commit_sha' => ['nullable', 'string', 'max:64'],
        ];
    }
}
