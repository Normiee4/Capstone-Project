<?php

namespace App\Http\Controllers;

use App\Models\Role;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Role::where('role_status', 'active')->orderBy('role_id')->get(['role_id', 'role_name']),
        ]);
    }
}
