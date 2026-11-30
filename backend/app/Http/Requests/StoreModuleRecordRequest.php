<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreModuleRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'aggregate_key' => ['nullable', 'string', 'max:150'],
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'completed', 'approved', 'archived'])],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'payload' => ['required', 'array'],
            'source' => ['sometimes', Rule::in(['manual', 'import', 'api', 'webhook'])],
        ];
    }
}
