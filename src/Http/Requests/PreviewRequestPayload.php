<?php

namespace HazemHammad\PostmanClone\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PreviewRequestPayload extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'url' => ['required', 'string'],
            'environment_id' => ['nullable', 'string'],
            'headers' => ['nullable', 'array'],
            'headers.*.key' => ['required_with:headers.*.value', 'string'],
            'headers.*.value' => ['nullable', 'string'],
            'params' => ['nullable', 'array'],
            'params.*.key' => ['required_with:params.*.value', 'string'],
            'params.*.value' => ['nullable', 'string'],
            'body' => ['nullable'],
        ];
    }
}
