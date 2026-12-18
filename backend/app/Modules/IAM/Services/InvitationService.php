<?php

namespace App\Modules\IAM\Services;

use App\Models\User;
use App\Notifications\UserInvited;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

class InvitationService
{
    public function __construct(private AuditService $audit) {}

    /**
     * @param  array{name: string, email: string, role_id: int, department_id: ?int}  $data
     * @return array{user: User, invite_url: string, email_sent: bool}
     */
    public function invite(array $data): array
    {
        // Unusable random password until the invitee sets their own.
        $user = User::create($data + ['password' => Str::random(64), 'status' => 'invited']);

        return $this->issue($user);
    }

    /**
     * Issue a fresh link. Any earlier link for this user stops working.
     *
     * @return array{user: User, invite_url: string, email_sent: bool}
     */
    public function issue(User $user): array
    {
        $token = Password::broker('invitations')->createToken($user);
        $user->update(['invited_at' => now()]);

        $url = config('app.frontend_url').'/accept-invite?'.http_build_query([
            'token' => $token,
            'email' => $user->email,
        ]);

        try {
            $user->notify(new UserInvited($url));
            // These drivers accept mail but never deliver it.
            $sent = ! in_array(config('mail.default'), ['log', 'array'], true);
        } catch (Throwable $e) {
            // The admin can still share the returned link by hand.
            report($e);
            $sent = false;
        }

        $this->audit->log('user.invited', $user, ['role' => $user->role?->role_name, 'email_sent' => $sent]);

        return ['user' => $user, 'invite_url' => $url, 'email_sent' => $sent];
    }

    /**
     * @param  array<string, string>  $credentials
     */
    public function accept(array $credentials): bool
    {
        $status = Password::broker('invitations')->reset(
            $credentials + ['status' => 'invited'],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'status' => 'active',
                    'email_verified_at' => now(),
                ])->save();

                $this->audit->log('invitation.accepted', $user, actor: $user);
            },
        );

        return $status === Password::PASSWORD_RESET;
    }
}
