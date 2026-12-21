<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\OrderTracking\SupplierCheque;
use App\Models\User;
use App\Modules\OrderTracking\Services\CatalogAccess;
use App\Modules\OrderTracking\Services\SupplierChequeService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChequeController extends Controller
{
    public function __construct(
        private readonly SupplierChequeService $chequeService,
    ) {}

    public function store(Request $request, PurchaseOrder $po): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $deal = $po->deal;
        abort_unless($deal === null
            ? CatalogAccess::canRestock($actor)
            : $actor->hasAction(Action::TRACKING_ACT, $deal->stages()->where('stage', 'purchasing')->firstOrFail()), 403);

        $validated = $request->validate([
            'cheque_number' => ['required', 'string', 'max:50'],
            'cheque_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999999999.99'],
            'bank' => ['nullable', 'string', 'max:100'],
        ]);

        $result = $this->chequeService->create($po, $actor, $validated);
        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result, 201);
    }

    public function index(Request $request, PurchaseOrder $po): JsonResponse
    {
        $this->authorizeView($request, $po);

        return response()->json(['data' => $this->chequeService->index($po)]);
    }

    public function print(Request $request, SupplierCheque $cheque): JsonResponse
    {
        $this->authorizeView($request, $cheque->purchaseOrder);

        return response()->json($this->chequeService->printShape($cheque));
    }

    private function authorizeView(Request $request, PurchaseOrder $po): void
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $deal = $po->deal;
        abort_unless($deal === null
            ? CatalogAccess::canRead($actor)
            : $actor->hasAction(Action::TRACKING_VIEW, $deal), 403);
    }
}
