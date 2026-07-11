<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreRepositoryRequest extends FormRequest
{
    /**
     * Any authenticated User may submit a Repository (owned by themselves).
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Public GitHub repositories only for now (OQ-9): a well-formed
     * `https://github.com/{owner}/{repo}` URL, with an optional ref.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'url' => [
                'required',
                'string',
                'max:2048',
                'regex:#^https?://(www\.)?github\.com/[\w.-]+/[\w.-]+?(\.git)?/?$#i',
            ],
            'ref' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Get custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'url.regex' => 'Enter a public GitHub repository URL, e.g. https://github.com/owner/repo.',
        ];
    }
}
