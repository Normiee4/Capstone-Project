<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\User;
use App\Modules\OrderTracking\Services\InventoryService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
    ) {
    }

    public function lookup(Request $request, string $po_number): JsonResponse
    {
        $po = PurchaseOrder::query()
            ->where('po_number', $po_number)
            ->first();

        if ($po === null) {
            abort_unless($request->user() instanceof User, 401);
            return response()->json([
                'check_name' => 'PoExists',
                'reason' => 'The purchase order does not exist.',
            ], 422);
        }

        $deal = $po->deal()->firstOrFail();
        $inventoryStage = $deal->stages()
            ->where('stage', 'inventory')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_ACT, $inventoryStage), 403);

        if ($po->status === 'draft') {
            return response()->json([
                'check_name' => 'PoExists',
                'reason' => 'The purchase order does not exist or is not active.',
            ], 422);
        }

        if (!in_array($po->status, ['generated', 'partially_received', 'received'], true)) {
            return response()->json([
                'check_name' => 'PoOpen',
                'reason' => 'The purchase order is not open for receiving.',
            ], 422);
        }

        return response()->json($this->inventoryService->lookup($po));
    }

    public function receive(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'po_number' => ['required', 'string', 'max:100'],
            'dr_number' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.po_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer'],
            'items.*.serials' => ['sometimes', 'array'],
            'items.*.serials.*' => ['string', 'max:255'],
        ]);

        $po = PurchaseOrder::query()
            ->where('po_number', $validated['po_number'])
            ->first();

        if ($po === null) {
            return response()->json([
                'check_name' => 'PoExists',
                'reason' => 'The purchase order does not exist.',
            ], 422);
        }

        $deal = $po->deal()->firstOrFail();
        $inventoryStage = $deal->stages()
            ->where('stage', 'inventory')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_ACT, $inventoryStage), 403);

        if (!in_array($inventoryStage->status, ['in_progress', 'partial'], true)) {
            abort(403);
        }

        $result = $this->inventoryService->receive($po, $actor, $validated);
        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result, 201);
    }
}
