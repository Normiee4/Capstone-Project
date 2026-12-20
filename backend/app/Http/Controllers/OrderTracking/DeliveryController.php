<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\Delivery;
use App\Models\User;
use App\Modules\OrderTracking\Services\DeliveryService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeliveryController extends Controller
{
    public function __construct(
        private readonly DeliveryService $deliveryService,
    ) {
    }

    public function schedule(Request $request, Deal $deal): JsonResponse
    {
        $this->authorizeStage($request, $deal);

        $validated = $request->validate([
            'schedule_date' => ['required', 'date_format:Y-m-d'],
            'slot' => ['required', 'in:AM,PM'],
            'address' => ['required', 'string', 'max:500'],
            'personnel' => ['required', 'array', 'min:1', 'max:10'],
            'personnel.*' => ['required', 'string', 'max:100'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $result = $this->deliveryService->schedule($deal, $actor, $validated);

        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result, 201);
    }

    public function confirm(Request $request, Delivery $delivery): JsonResponse
    {
        $deal = $delivery->deal()->firstOrFail();
        $this->authorizeStage($request, $deal);

        $validated = $request->validate([
            'cod_collected_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $result = $this->deliveryService->confirm($delivery, $actor, $validated);

        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result);
    }

    private function authorizeStage(Request $request, Deal $deal): void
    {
        $deliveryStage = $deal->stages()
            ->where('stage', 'delivery')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_ACT, $deliveryStage), 403);

        if ($deliveryStage->status !== 'in_progress') {
            abort(403);
        }
    }
}
