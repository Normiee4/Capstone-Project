<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // A refresh token may only be exchanged at /auth/refresh, never used as an access token.
        $token = $user?->currentAccessToken();
        if ($token instanceof PersonalAccessToken && $token->name === 'refresh-token') {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $user || $user->status !== 'active') {
            return response()->json([
                'message' => 'Account is not active.',
            ], 403);
        }

        return $next($request);
    }
}
