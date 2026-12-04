<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\ImportFailure;
use App\Modules\OrderTracking\Services\DealImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImportFailureController extends Controller
{
    public function __construct(private readonly DealImportService $dealImportService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'in:needs_fixing,resolved'],
        ]);

        $failures = ImportFailure::query()
            ->when(
                isset($validated['status']),
                fn ($query) => $query->where('status', $validated['status']),
            )
            ->latest('last_attempt_at')
            ->paginate(15);

        return response()->json($failures);
    }

    public function retry(ImportFailure $failure): JsonResponse
    {
        $result = $this->dealImportService->retry($failure);

        if ($result instanceof Deal) {
            return response()->json([
                'data' => [
                    'deal_id' => $result->deal_id,
                    'deal_number' => $result->deal_number,
                ],
            ]);
        }

        if ($result->status === 'resolved') {
            return response()->json(['data' => $result]);
        }

        return response()->json([
            'message' => 'The deal still fails Lead CRM checks.',
            'data' => $result,
        ], 422);
    }
}
