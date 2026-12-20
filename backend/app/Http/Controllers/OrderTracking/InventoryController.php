<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\OrderTracking\ReceivingReport;
use App\Models\User;
use App\Modules\OrderTracking\Services\CatalogAccess;
use App\Modules\OrderTracking\Services\InventoryService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
    ) {}

    public function index(Deal $deal): JsonResponse
    {
        return response()->json(['data' => $this->inventoryService->forDeal($deal)]);
    }

    public function lookup(Request $request, string $po_number): JsonResponse
    {
        $po = PurchaseOrder::query()->where('po_number', $po_number)->first();
        if ($po === null) {
            return $this->unknownPo();
        }

        $this->authorizeReceiving($request, $po);

        if ($po->status === 'draft') {
            return response()->json([
                'check_name' => 'PoExists',
                'reason' => 'The purchase order does not exist or is not active.',
            ], 422);
        }

        if (! in_array($po->status, ['generated', 'partially_received', 'received'], true)) {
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
            'post' => ['sometimes', 'boolean'],
            ...$this->contentRules(),
        ]);

        $po = PurchaseOrder::query()->where('po_number', $validated['po_number'])->first();
        if ($po === null) {
            return $this->unknownPo();
        }

        $actor = $this->authorizeReceiving($request, $po);

        return $this->respond($this->inventoryService->receive($po, $actor, $validated), 201);
    }

    public function update(Request $request, ReceivingReport $rr): JsonResponse
    {
        $actor = $this->authorizeReceiving($request, $rr->purchaseOrder);
        $validated = $request->validate($this->contentRules());

        return $this->respond($this->inventoryService->update($rr, $actor, $validated));
    }

    public function post(Request $request, ReceivingReport $rr): JsonResponse
    {
        $actor = $this->authorizeReceiving($request, $rr->purchaseOrder);

        return $this->respond($this->inventoryService->post($rr, $actor));
    }

    /**
     * Checks the permission only. The service checks the stage status under a row lock.
     */
    private function authorizeReceiving(Request $request, PurchaseOrder $po): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $allowed = $po->deal === null
            ? CatalogAccess::canReceive($actor)
            : $actor->hasAction(
                Action::TRACKING_ACT,
                $po->deal->stages()->where('stage', 'inventory')->firstOrFail(),
            );
        abort_unless($allowed, 403);

        return $actor;
    }

    private function contentRules(): array
    {
        return [
            'dr_number' => ['nullable', 'string', 'max:100'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.po_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer'],
            'items.*.unit_cost' => ['sometimes', 'nullable', 'decimal:0,2', 'gt:0', 'max:9999999999999.99'],
            'items.*.serials' => ['sometimes', 'array'],
            'items.*.serials.*' => ['string', 'max:255'],
        ];
    }

    private function respond(array $result, int $status = 200): JsonResponse
    {
        return array_key_exists('failure', $result)
            ? response()->json($result['failure'], 422)
            : response()->json($result, $status);
    }

    private function unknownPo(): JsonResponse
    {
        return response()->json([
            'check_name' => 'PoExists',
            'reason' => 'The purchase order does not exist.',
        ], 422);
    }
}
