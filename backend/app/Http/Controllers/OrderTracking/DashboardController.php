<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\OrderTracking\Services\StageDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The caller's stage dashboard for the workspace Overview (dashboards.md, v7.4).
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly StageDashboardService $dashboards,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return response()->json($this->dashboards->forUser($actor));
    }
}
