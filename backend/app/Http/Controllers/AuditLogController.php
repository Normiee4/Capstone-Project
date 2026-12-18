<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? null;

        $logs = AuditLog::query()
            // Issued automatically every 15 minutes per session, not a user action.
            ->where('event', '!=', 'token.refreshed')
            ->when($search, fn ($query) => $query->whereAny(
                ['event', 'actor_label', 'subject_label'],
                'like',
                "%{$search}%",
            ))
            ->orderByDesc('id')
            ->paginate(25);

        return JsonResource::collection($logs);
    }
}
