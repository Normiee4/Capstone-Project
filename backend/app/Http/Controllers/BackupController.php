<?php

namespace App\Http\Controllers;

use App\Modules\Backup\Services\BackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;

class BackupController extends Controller implements HasMiddleware
{
    public function __construct(private BackupService $backups) {}

    public static function middleware(): array
    {
        return [
            // Backups cover every department, so a department-scoped grant is not enough.
            function (Request $request, \Closure $next) {
                abort_unless($request->user()->role?->role_name === 'super_admin', 403);

                return $next($request);
            },
        ];
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->backups->all(),
            'settings' => $this->backups->settings(),
            'disk' => config('filesystems.default'),
        ]);
    }

    public function store(): JsonResponse
    {
        return response()->json(['data' => $this->backups->create()], 201);
    }

    public function restore(Request $request, string $backup): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'in:RESTORE']]);
        abort_unless($this->backups->exists($backup), 404, 'Backup not found.');

        return response()->json(['safety_backup' => $this->backups->restore($backup)]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $settings = $request->validate([
            'frequency' => ['required', 'in:daily,weekly'],
            'time' => ['required', 'date_format:H:i'],
            'timezone' => ['required', 'timezone'],
            'retention_days' => ['required', 'integer', 'between:1,365'],
        ]);

        $this->backups->saveSettings($settings);

        return response()->json(['settings' => $settings]);
    }
}
