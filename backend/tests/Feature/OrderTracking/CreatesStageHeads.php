<?php

namespace Tests\Feature\OrderTracking;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;

/**
 * Since v7.2 only a stage's department head approves and moves it, and a
 * super admin only views. Tests that act as a manager use this head.
 */
trait CreatesStageHeads
{
    private function stageHead(string $stageKey): User
    {
        $department = Department::query()->firstOrCreate(
            ['stage' => $stageKey],
            [
                'department_name' => ucfirst(str_replace('_', ' ', $stageKey)).' Department',
                'department_status' => 'active',
            ],
        );

        return User::factory()->create([
            'role_id' => Role::where('role_name', 'dept_head')->value('role_id'),
            'department_id' => $department->department_id,
            'status' => 'active',
        ]);
    }
}
