<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $departments = Department::query()
            ->when(
                $actor->role?->role_name !== 'super_admin',
                fn ($query) => $query->where('department_id', $actor->department_id),
            )
            ->with(['users' => fn ($query) => $query
                ->whereHas('role', fn ($role) => $role->where('role_name', 'dept_head'))])
            ->withCount(['users', 'modules'])
            ->orderBy('department_name')
            ->get();

        return response()->json([
            'data' => $departments->map(fn (Department $department): array => [
                'department_id' => $department->department_id,
                'name' => $department->department_name,
                'description' => $department->department_description,
                'status' => $department->department_status,
                'heads' => $department->users->pluck('name')->all(),
                'users_count' => $department->users_count,
                'modules_count' => $department->modules_count,
            ]),
        ]);
    }
}
