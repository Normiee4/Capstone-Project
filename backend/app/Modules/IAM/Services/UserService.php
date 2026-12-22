<?php

namespace App\Modules\IAM\Services;

use App\Models\OrderTracking\StageAssignment;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UserService
{
    /**
     * Create a new class instance.
     */
    public function __construct(private AuditService $audit)
    {

    }


    // business logics on how audit logging of user actions works
    public function create(array $data) : User
    {
        $user = User::create($data); 
        $this->audit->log('user.created', $user);
        return $user;
    }

    public function update(User $user, array $data): User
    {
        DB::transaction(function () use ($user, $data): void {
            $user->update($data);

            // An Order Tracking assignment is only for the user's own department's
            // stage, so a department change removes the others (v7.2).
            if ($user->wasChanged('department_id')) {
                $stage = $user->fresh()->departmentStage();
                StageAssignment::query()
                    ->where('user_id', $user->getKey())
                    ->when($stage !== null, fn ($query) => $query->where('stage', '!=', $stage))
                    ->get()
                    ->each->delete();
            }
        });
        $this->audit->log('user.updated', $user, [
            'changes' => Arr::except($user->getChanges(), ['password', 'updated_at']),
        ] + ($user->wasChanged('password') ? ['password_changed' => true] : []));
        return $user;
    }

    public function delete(User $user): void
    {
        $user->delete();
        $this->audit->log('user.deleted', $user);
    }
}
