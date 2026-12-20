<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\User;
use App\Modules\OrderTracking\Services\AccountingApprovalService;
use App\Modules\OrderTracking\Services\AccountingHoldService;
use App\Modules\OrderTracking\Services\AccountingReturnService;
use App\Modules\OrderTracking\Services\AccountingValidationService;
use App\Modules\OrderTracking\Services\UnpaidDealsService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountingApprovalController extends Controller
{
    public function __construct(
        private readonly AccountingApprovalService $accountingApprovalService,
        private readonly AccountingValidationService $accountingValidationService,
        private readonly AccountingReturnService $accountingReturnService,
        private readonly AccountingHoldService $accountingHoldService,
        private readonly UnpaidDealsService $unpaidDealsService,
    ) {}

    public function unpaidDeals(Request $request, Deal $deal): JsonResponse
    {
        $this->authorizeStage($request, $deal, Action::TRACKING_ACT);

        return response()->json(['data' => $this->unpaidDealsService->forClientOf($deal)]);
    }

    public function validate(Request $request, Deal $deal): JsonResponse
    {
        $actor = $this->authorizeStage($request, $deal, Action::TRACKING_ACT);

        $validated = $request->validate([
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = $this->accountingValidationService->validate($deal, $actor, $validated['remarks'] ?? null);

        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result);
    }

    public function approve(Request $request, Deal $deal): JsonResponse
    {
        $actor = $this->authorizeStage($request, $deal, Action::TRACKING_STAGE_APPROVE);

        $request->validate([
            'service_only' => ['sometimes', 'boolean'],
        ]);

        return response()->json(
            $this->accountingApprovalService->approve($deal, $actor, $request->boolean('service_only')),
        );
    }

    public function hold(Request $request, Deal $deal): JsonResponse
    {
        $actor = $this->authorizeStage($request, $deal, Action::TRACKING_STAGE_APPROVE);

        return response()->json(
            $this->accountingHoldService->hold($deal, $actor, $this->reason($request)),
        );
    }

    public function release(Request $request, Deal $deal): JsonResponse
    {
        $actor = $this->authorizeStage($request, $deal, Action::TRACKING_STAGE_APPROVE);

        return response()->json($this->accountingHoldService->release($deal, $actor));
    }

    public function returnDeal(Request $request, Deal $deal): JsonResponse
    {
        $actor = $this->authorizeStage($request, $deal, Action::TRACKING_STAGE_APPROVE);

        return response()->json(
            $this->accountingReturnService->returnDeal($deal, $actor, $this->reason($request)),
        );
    }

    private function reason(Request $request): string
    {
        return $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ])['reason'];
    }

    private function authorizeStage(Request $request, Deal $deal, string $action): User
    {
        $accountingStage = $deal->stages()
            ->where('stage', 'accounting')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction($action, $accountingStage), 403);

        return $actor;
    }
}
