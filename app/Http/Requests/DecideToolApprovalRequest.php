<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DecideToolApprovalRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'approved' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
