<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\PaymentTerm;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\User;
use App\Modules\OrderTracking\Services\CatalogAccess;
use App\Modules\OrderTracking\Services\PurchaseOrderService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly PurchaseOrderService $purchaseOrderService,
    ) {}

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
            ...$this->headerRules(),
            'source_type' => ['required', 'string'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'supplier_id')],
            'salesperson_name' => ['required', 'string', 'max:255'],
            'deal_remark' => ['required', 'string', 'max:5000'],
            'items' => ['sometimes', 'array'],
            'items.*.deal_item_id' => ['required', 'integer'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'product_id')],
            'items.*.quantity_ordered' => ['required', 'integer'],
            'items.*.unit_cost' => ['sometimes'],
        ]);

        $result = $this->purchaseOrderService->create($deal, $actor, $validated);
        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result, 201);
    }

    public function storeRestock(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless(CatalogAccess::canRestock($actor), 403);

        $validated = $request->validate([
            ...$this->headerRules(),
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'supplier_id')],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'product_id')],
            'items.*.quantity_ordered' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'items.*.unit_cost' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999999999.99'],
        ]);

        return response()->json($this->purchaseOrderService->createRestock($actor, $validated), 201);
    }

    public function update(Request $request, PurchaseOrder $po): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $deal = $po->deal;
        $allowed = $deal === null
            ? CatalogAccess::canRestock($actor)
            : $actor->hasAction(
                Action::TRACKING_ACT,
                $deal->stages()->where('stage', 'purchasing')->firstOrFail(),
            );
        abort_unless($allowed, 403);

        $terms = $request->validate([
            'payment_term_id' => ['sometimes', 'nullable', 'integer', PaymentTerm::activeSupplierTermRule()],
            'ewt' => ['sometimes', 'boolean'],
        ]);
        if ($terms === []) {
            throw ValidationException::withMessages([
                'payment_term_id' => 'Send a payment term, an EWT flag, or both.',
            ]);
        }

        $result = $this->purchaseOrderService->updateTerms($po, $actor, $terms);
        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result);
    }

    public function preview(Request $request, PurchaseOrder $po): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $deal = $po->deal;
        $allowed = $deal === null
            ? CatalogAccess::canRead($actor)
            : $actor->hasAction(Action::TRACKING_VIEW, $deal);
        abort_unless($allowed, 403);

        return response()->json($this->purchaseOrderService->preview($po));
    }

    public function generate(Request $request, PurchaseOrder $po): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $deal = $po->deal;
        $allowed = $deal === null
            ? CatalogAccess::canRestock($actor)
            : $actor->hasAction(
                Action::TRACKING_ACT,
                $deal->stages()->where('stage', 'purchasing')->firstOrFail(),
            );
        abort_unless($allowed, 403);

        $result = $deal === null
            ? $this->purchaseOrderService->generateRestock($po)
            : $this->purchaseOrderService->generate($po, $deal, $actor);
        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result);
    }

    private function headerRules(): array
    {
        return [
            'po_number' => ['required', 'string', 'max:100', Rule::unique('purchase_orders', 'po_number')],
            'payment_term_id' => ['sometimes', 'nullable', 'integer', PaymentTerm::activeSupplierTermRule()],
            'ewt' => ['sometimes', 'boolean'],
            'request_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'delivery_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:3650'],
            'ship_to' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
