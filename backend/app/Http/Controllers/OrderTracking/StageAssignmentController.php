<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\OrderTracking\StageAssignment;
use App\Models\User;
use App\Modules\OrderTracking\Services\StageAssignmentService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Department heads assign their employees to their department's stage (v7.2).
 */
class StageAssignmentController extends Controller
{
    public function __construct(
        private readonly StageAssignmentService $assignments,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($actor->role?->role_name === 'super_admin') {
            $validated = $request->validate([
                'department_id' => ['required', 'integer', 'exists:departments,department_id'],
            ]);
            $department = Department::query()->findOrFail($validated['department_id']);
        } else {
            $department = $actor->department;
        }

        if ($department?->stage === null) {
            return response()->json(['stage' => null, 'data' => []]);
        }

        $rows = User::query()
            ->where('department_id', $department->department_id)
            ->whereHas('role', fn ($query) => $query->where('role_name', 'employee'))
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => $this->row($user, $department->stage))
            ->values();

        return response()->json(['stage' => $department->stage, 'data' => $rows]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasAction(Action::TRACKING_ASSIGN, $user), 403);

        $validated = $request->validate([
            'assigned' => ['required', 'boolean'],
        ]);

        $stage = $user->departmentStage();
        abort_if($stage === null, 422, "The user's department has no Order Tracking stage.");

        if ($validated['assigned']) {
            $this->assignments->assign($actor, $user, $stage);
        } else {
            StageAssignment::query()
                ->where('user_id', $user->getKey())
                ->where('stage', $stage)
                ->get()
                ->each(fn (StageAssignment $assignment) => $this->assignments->remove($actor, $assignment));
        }

        return response()->json($this->row($user, $stage));
    }

    /**
     * @return array{user_id: int, name: string, assigned: bool}
     */
    private function row(User $user, string $stage): array
    {
        return [
            'user_id' => (int) $user->getKey(),
            'name' => $user->name,
            'assigned' => StageAssignment::query()
                ->where('user_id', $user->getKey())
                ->where('stage', $stage)
                ->exists(),
        ];
    }
}
