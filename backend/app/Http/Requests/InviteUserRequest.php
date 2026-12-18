<?php

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route-level ability + controller guardrails
    }

    public function rules(): array
    {
        $isSuperAdmin = $this->integer('role_id') === (int) Role::where('role_name', 'super_admin')->value('role_id');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role_id' => ['required', 'integer', 'exists:roles,role_id'],
            'department_id' => [
                Rule::requiredIf(! $isSuperAdmin),
                Rule::prohibitedIf($isSuperAdmin),
                'nullable',
                'integer',
                'exists:departments,department_id',
            ],
        ];
    }
}
