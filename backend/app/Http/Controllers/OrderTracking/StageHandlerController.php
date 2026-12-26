<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\User;
use App\Modules\OrderTracking\Services\StageHandlerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StageHandlerController extends Controller
{
    public function __construct(
        private readonly StageHandlerService $handlers,
    ) {}

    public function update(Request $request, Deal $deal, string $stage): JsonResponse
    {
        abort_unless(in_array($stage, DealStage::CLAIMABLE, true), 404);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($this->handlers->eligible($actor, $stage), 403);

        $validated = $request->validate([
            'user_id' => ['present', 'nullable', 'integer', 'exists:users,id'],
        ]);
        $userId = $validated['user_id'] === null ? null : (int) $validated['user_id'];

        return response()->json(['data' => $this->handlers->set($deal, $stage, $actor, $userId)]);
    }
}
