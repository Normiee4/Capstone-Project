<?php

namespace App\Http\Controllers;

use App\Http\Requests\InviteUserRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use App\Modules\IAM\Services\InvitationService;
use App\Modules\IAM\Services\PasswordResetService;
use App\Modules\IAM\Services\UserService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class UserController extends Controller
{
    // constructor for using UserService Business Logic
    public function __construct(
        private UserService $userService,
        private PasswordResetService $passwordReset,
        private InvitationService $invitations,
    ) {}

    // display records with Eager Loading and Pagination
    public function index(Request $request)
    {
        $actor = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:invited,active,suspended'],
        ]);

        $query = User::query()->with(['role.permissions', 'department']);

        // if actor is not super admin, find dept id and its role (dept head or dept employee)
        if ($actor->role?->role_name !== 'super_admin') {
            $query->where('department_id', $actor->department_id)
                ->whereHas('role', fn ($q) => $q->where('role_name', 'employee'));
        }

        $query
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->whereAny(['name', 'email'], 'like', "%{$term}%"))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('id');

        return UserResource::collection($query->paginate(15));
    }

    // CREATE USER
    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->guardProvisioning($request->user(), $data);

        $user = $this->userService->create($data);

        return (new UserResource($user))
            ->response()
            ->setStatusCode(201);
    }

    public function show(User $user)
    {
        return new UserResource($user->loadMissing(['role.permissions', 'department']));
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        $data = $request->validated();

        $this->guardUpdate($request->user(), $user, $data);

        $user = $this->userService->update($user, $data);

        return new UserResource($user->loadMissing(['role.permissions', 'department']));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->guardDelete($request->user(), $user);

        $this->userService->delete($user);

        return response()->json(['message' => 'User deleted successfully']);
    }

    public function sendPasswordReset(User $user): JsonResponse
    {
        $status = $this->passwordReset->sendLink($user);

        // A second request inside the throttle window sends nothing; say so instead of "sent".
        abort_unless($status === Password::RESET_LINK_SENT, 422, __($status));

        return response()->json(['message' => 'Password reset link sent.']);
    }

    public function invite(InviteUserRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->guardProvisioning($request->user(), $data);

        return $this->invitationResponse($this->invitations->invite($data), 201);
    }

    public function resendInvite(Request $request, User $user): JsonResponse
    {
        // The link activates the target's role, so reissuing needs the same right as inviting it.
        $this->guardProvisioning($request->user(), $user->only(['role_id', 'department_id']));

        abort_unless($user->status === 'invited', 422, 'This user has no pending invitation.');

        return $this->invitationResponse($this->invitations->issue($user));
    }

    /**
     * @param  array{user: User, invite_url: string, email_sent: bool}  $result
     */
    private function invitationResponse(array $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => new UserResource($result['user']->loadMissing(['role.permissions', 'department'])),
            'invite_url' => $result['invite_url'],
            'email_sent' => $result['email_sent'],
        ], $status);
    }

    /**
     * Super Admin may provision any account. A Department Head may only
     * invite employees into their own department.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardProvisioning(User $actor, array $data): void
    {
        if ($actor->hasAction(Action::USERS_CREATE)) {
            return;
        }

        $employeeRoleId = Role::where('role_name', 'employee')->value('role_id');

        abort_unless(
            (int) ($data['role_id'] ?? 0) === (int) $employeeRoleId
            && (int) ($data['department_id'] ?? 0) === (int) $actor->department_id,
            403,
            'Department heads may only invite employees into their own department.',
        );
    }

    /**
     * A Department Head may update employees in their own department only,
     * and may not reassign roles/departments or force invitation states.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardUpdate(User $actor, User $target, array $data): void
    {
        $leavesRole = array_key_exists('role_id', $data)
            && $data['role_id'] !== null
            && (int) $data['role_id'] !== (int) $target->role_id;
        $leavesActive = array_key_exists('status', $data)
            && $data['status'] !== null
            && $data['status'] !== 'active';

        if ($leavesRole || $leavesActive) {
            $this->guardLastSuperAdmin($target);
        }

        if ($actor->hasAction(Action::ROLES_ASSIGN)) {
            return;
        }

        abort_unless($target->role?->role_name === 'employee', 403);

        if (array_key_exists('role_id', $data)
            && $data['role_id'] !== null
            && (int) $data['role_id'] !== (int) $target->role_id) {
            abort(403, 'You may not change the role of this user.');
        }

        if (array_key_exists('department_id', $data)
            && $data['department_id'] !== null
            && (int) $data['department_id'] !== (int) $target->department_id) {
            abort(403, 'You may not move this user to another department.');
        }

        if (array_key_exists('status', $data)
            && $data['status'] !== null
            && ! in_array($data['status'], ['active', 'suspended'], true)) {
            abort(403, 'You may only enable or disable this user.');
        }
    }

    private function guardDelete(User $actor, User $target): void
    {
        abort_if($actor->id === $target->id, 403, 'You may not delete your own account.');

        $this->guardLastSuperAdmin($target);
    }

    /**
     * The system keeps at least one active Super Admin: the last one may not
     * be deleted, demoted or suspended. Suspended Super Admins do not count.
     */
    private function guardLastSuperAdmin(User $target): void
    {
        $superAdminRoleId = Role::where('role_name', 'super_admin')->value('role_id');

        if ((int) $target->role_id !== (int) $superAdminRoleId || $target->status !== 'active') {
            return;
        }

        $otherActiveSuperAdmins = User::where('role_id', $superAdminRoleId)
            ->where('status', 'active')
            ->whereKeyNot($target->getKey())
            ->count();

        abort_if($otherActiveSuperAdmins === 0, 403, 'You may not remove the last super admin.');
    }
}
