<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreModuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'department_id' => ['required', 'integer', 'exists:departments,department_id'],
            'name' => ['required', 'string', 'max:150'],
            'address_key' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:modules,address_key'],
            'aggregate_record' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'type' => ['required', Rule::in(['native', 'external'])],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'connection_status' => ['sometimes', Rule::in(['connected', 'disconnected', 'pending', 'n/a'])],
            'connection_config' => ['nullable', 'array'],
            'creates_deals' => ['sometimes', 'boolean'],
            'fields' => ['sometimes', 'array'],
            'fields.*.field_name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'fields.*.field_type' => ['required', Rule::in(['int', 'amount', 'text', 'date', 'status', 'items'])],
            'fields.*.is_required' => ['sometimes', 'boolean'],
            'fields.*.enum_options' => ['required_if:fields.*.field_type,status', 'nullable', 'array', 'min:1'],
            'fields.*.enum_options.*' => ['string'],
            'records' => ['sometimes', 'array'],
            'import_file' => ['sometimes', 'file', 'mimes:csv,txt'],
        ];
    }
}
