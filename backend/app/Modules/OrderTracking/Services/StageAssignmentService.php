<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\OrderTracking\StageAssignment;
use App\Models\User;
use App\Support\Action;
use InvalidArgumentException;

class StageAssignmentService
{
    public function assign(User $actor, User $employee, string $stage): StageAssignment
    {
        $this->guard($actor, $employee);
        $allowedStages = ['lead_crm', 'accounting', 'purchasing', 'inventory', 'technical', 'invoice', 'delivery', 'collection'];
        if (! in_array($stage, $allowedStages, true)) {
            throw new InvalidArgumentException('Invalid tracking stage.');
        }
        // An employee works only on their own department's stage (v7.2).
        abort_if($employee->departmentStage() !== $stage, 422, "The stage is not the employee's department stage.");

        $assignment = StageAssignment::firstOrCreate([
            'user_id' => $employee->id,
            'stage' => $stage,
        ]);

        return $assignment;
    }

    public function remove(User $actor, StageAssignment $assignment): bool
    {
        $employee = $assignment->user;
        $this->guard($actor, $employee);

        $deleted = (bool) $assignment->delete();

        return $deleted;
    }

    private function guard(User $actor, User $employee): void
    {
        if (! $actor->hasAction(Action::TRACKING_ASSIGN, $employee)) {
            abort(403);
        }
    }
}
