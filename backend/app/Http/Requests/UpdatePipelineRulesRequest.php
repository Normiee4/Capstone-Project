<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePipelineRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rules' => ['required', 'array'],
            'rules.*.field_name' => ['required', 'string', 'max:100'],
            'rules.*.rule_type' => ['required', Rule::in(['required', 'min', 'max', 'regex', 'in'])],
            'rules.*.rule_value' => ['nullable', 'string'],
            'rules.*.error_message' => ['nullable', 'string', 'max:255'],
            'rules.*.is_active' => ['sometimes', 'boolean'],
        ];
    }
}
