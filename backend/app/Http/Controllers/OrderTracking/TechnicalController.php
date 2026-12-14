<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\User;
use App\Modules\OrderTracking\Services\TechnicalService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TechnicalController extends Controller
{
    public function __construct(
        private readonly TechnicalService $technicalService,
    ) {
    }

    public function route(Request $request, Deal $deal): JsonResponse
    {
        $inventoryStage = $deal->stages()
            ->where('stage', 'inventory')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_ACT, $inventoryStage), 403);

        $validated = $request->validate([
            'technical_required' => ['required', 'boolean'],
        ]);

        return response()->json($this->technicalService->route(
            $deal,
            $actor,
            (bool) $validated['technical_required'],
        ));
    }

    public function approve(Request $request, Deal $deal): JsonResponse
    {
        $technicalStage = $deal->stages()
            ->where('stage', 'technical')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_STAGE_APPROVE, $technicalStage), 403);

        return response()->json($this->technicalService->approve($deal, $actor));
    }

    public function show(Request $request, Deal $deal): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_VIEW, $deal), 403);

        return response()->json($this->technicalService->show($deal));
    }
}
