<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImportModuleRecordsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'records' => ['required_without:import_file', 'array'],
            'import_file' => ['required_without:records', 'file', 'mimes:csv,txt'],
        ];
    }
}
