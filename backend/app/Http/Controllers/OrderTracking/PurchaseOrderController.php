<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\User;
use App\Modules\OrderTracking\Services\PurchaseOrderService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly PurchaseOrderService $purchaseOrderService,
    ) {
    }

    public function index(Deal $deal): JsonResponse
    {
        return response()->json([
            'data' => $this->purchaseOrderService->index($deal),
        ]);
    }

    public function store(Request $request, Deal $deal): JsonResponse
    {
        $purchasingStage = $deal->stages()
            ->where('stage', 'purchasing')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_ACT, $purchasingStage), 403);

        $validated = $request->validate([
            'po_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('purchase_orders', 'po_number'),
            ],
            'source_type' => ['required', 'string'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'payment_term_id' => [
                'nullable',
                'integer',
                Rule::exists('payment_terms', 'id')->where(
                    fn ($query) => $query
                        ->where('type', 'supplier')
                        ->where('is_active', true),
                ),
            ],
            'items' => ['sometimes', 'array'],
            'items.*.deal_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer'],
            'items.*.unit_cost' => ['sometimes'],
        ]);

        $result = $this->purchaseOrderService->create($deal, $actor, $validated);
        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result, 201);
    }

    public function preview(Request $request, PurchaseOrder $po): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $deal = $po->deal()->firstOrFail();
        abort_unless($actor->hasAction(Action::TRACKING_VIEW, $deal), 403);

        return response()->json($this->purchaseOrderService->preview($po));
    }

    public function generate(Request $request, PurchaseOrder $po): JsonResponse
    {
        $deal = $po->deal()->firstOrFail();
        $purchasingStage = $deal->stages()
            ->where('stage', 'purchasing')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_ACT, $purchasingStage), 403);

        $result = $this->purchaseOrderService->generate($po, $deal, $actor);
        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result);
    }
}
