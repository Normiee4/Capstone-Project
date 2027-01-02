<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateModuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $moduleId = $this->route('module')?->module_id ?? $this->route('module');

        return [
            'department_id' => ['sometimes', 'integer', 'exists:departments,department_id'],
            'name' => ['sometimes', 'string', 'max:150'],
            'address_key' => [
                'sometimes',
                'string',
                'max:100',
                'alpha_dash',
                Rule::unique('modules', 'address_key')->ignore($moduleId, 'module_id'),
            ],
            'aggregate_record' => ['sometimes', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'type' => ['sometimes', Rule::in(['native', 'external'])],
            'connection_status' => ['sometimes', Rule::in(['connected', 'disconnected', 'pending', 'n/a'])],
            'connection_config' => ['nullable', 'array'],
            'creates_deals' => ['sometimes', 'boolean'],
            'fields' => ['sometimes', 'array'],
            'fields.*.field_name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'fields.*.field_type' => ['required', Rule::in(['int', 'amount', 'text', 'date', 'status', 'items'])],
            'fields.*.is_required' => ['sometimes', 'boolean'],
            'fields.*.enum_options' => ['required_if:fields.*.field_type,status', 'nullable', 'array', 'min:1'],
            'fields.*.enum_options.*' => ['string'],
        ];
    }
}
