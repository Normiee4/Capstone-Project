<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResetPasswordRequest;
use App\Modules\IAM\Services\InvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class InvitationController extends Controller
{
    public function accept(ResetPasswordRequest $request, InvitationService $invitations): JsonResponse
    {
        if (! $invitations->accept($request->validated())) {
            throw ValidationException::withMessages([
                'token' => ['This invitation link is invalid or has expired. Ask your administrator for a new one.'],
            ]);
        }

        return response()->json(['message' => 'Your account is active. You can now sign in.']);
    }
}
