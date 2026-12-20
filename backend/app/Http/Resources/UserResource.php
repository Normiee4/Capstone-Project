<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'status' => $this->status,
            'role' => $this->role?->role_name,
            'role_id' => $this->role_id,
            'department_id' => $this->department_id,
            'department' => $this->department?->department_name,
            'actions' => $this->role?->permissions->pluck('action')->values()->all() ?? [],
            'invited_at' => $this->invited_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
        ];
    }
}
