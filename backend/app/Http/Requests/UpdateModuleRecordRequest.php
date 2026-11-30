<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateModuleRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'aggregate_key' => ['sometimes', 'nullable', 'string', 'max:150'],
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'completed', 'approved', 'archived'])],
            'assigned_to' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'payload' => ['sometimes', 'array'],
        ];
    }
}
