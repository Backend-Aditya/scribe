<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class SearchRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'max:1000'],
            'limit' => ['nullable', 'integer', 'between:1,40'],
            'document_ids' => ['nullable', 'array', 'max:100'],
            'document_ids.*' => ['string', 'ulid'],
        ];
    }
}
