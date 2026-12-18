<?php

namespace App\Modules\IAM\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class AuditService
{
    /**
     * Pass $actor when the action itself proves identity but no token is
     * attached to the request yet (sign-in, accepted invitation).
     */
    public function log(string $event, ?Model $subject = null, array $metadata = [], ?User $actor = null): void
    {
        $actor ??= auth('sanctum')->user();

        Log::info('audit: '.$event, [
            'user_id' => $actor?->getKey(),
            'subject_id' => $subject?->getKey(),
            'subject_type' => $subject ? get_class($subject) : null,
            'metadata' => $metadata,
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'at' => now()->toIso8601String(),
        ]);

        AuditLog::create([
            'user_id' => $actor?->getKey(),
            'actor_label' => $actor?->email,
            'event' => $event,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subject?->email ?? $subject?->name ?? $metadata['email'] ?? null,
            'metadata' => $metadata,
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
