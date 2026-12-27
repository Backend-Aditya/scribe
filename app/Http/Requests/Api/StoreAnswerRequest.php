<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreAnswerRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:2000'],
            'document_ids' => ['nullable', 'array', 'max:100'],
            'document_ids.*' => ['string', 'ulid'],
        ];
    }
}
