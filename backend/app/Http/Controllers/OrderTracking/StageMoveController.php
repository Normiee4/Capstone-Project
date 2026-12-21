<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\User;
use App\Modules\OrderTracking\Services\StageMoveService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StageMoveController extends Controller
{
    public function __construct(
        private readonly StageMoveService $stageMoveService,
    ) {}

    public function move(Request $request, Deal $deal, string $stage): JsonResponse
    {
        abort_unless(in_array($stage, StageMoveService::MOVABLE, true), 404);

        $dealStage = $deal->stages()->where('stage', $stage)->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        // Only the stage's department head moves it on (v7.2). Checked before the chain.
        abort_unless($actor->hasAction(Action::TRACKING_STAGE_MOVE, $dealStage), 403);

        $technicalRequired = null;
        if ($stage === 'inventory') {
            $validated = $request->validate([
                'technical_required' => ['required', 'boolean'],
            ]);
            $technicalRequired = (bool) $validated['technical_required'];
        }

        $result = $this->stageMoveService->move($deal, $stage, $actor, $technicalRequired);

        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result);
    }
}
