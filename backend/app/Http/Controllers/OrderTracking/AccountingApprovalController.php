<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\User;
use App\Modules\OrderTracking\Services\AccountingApprovalService;
use App\Modules\OrderTracking\Services\AccountingReturnService;
use App\Modules\OrderTracking\Services\AccountingValidationService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountingApprovalController extends Controller
{
    public function __construct(
        private readonly AccountingApprovalService $accountingApprovalService,
        private readonly AccountingValidationService $accountingValidationService,
        private readonly AccountingReturnService $accountingReturnService,
    ) {
    }

    public function validate(Request $request, Deal $deal): JsonResponse
    {
        $accountingStage = $deal->stages()
            ->where('stage', 'accounting')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_ACT, $accountingStage), 403);

        $result = $this->accountingValidationService->validate(
            $deal,
            $actor,
            $request->only([
                'payment_mode_id',
                'payment_term_id',
                'vat_type_id',
                'sale_category',
                'is_government',
            ]),
        );

        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json([
            'review' => $result['review'],
            'warnings' => $result['warnings'],
        ]);
    }

    public function approve(Request $request, Deal $deal): JsonResponse
    {
        $accountingStage = $deal->stages()
            ->where('stage', 'accounting')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_STAGE_APPROVE, $accountingStage), 403);

        return response()->json($this->accountingApprovalService->approve($deal, $actor));
    }

    public function returnDeal(Request $request, Deal $deal): JsonResponse
    {
        $accountingStage = $deal->stages()
            ->where('stage', 'accounting')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_STAGE_APPROVE, $accountingStage), 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return response()->json(
            $this->accountingReturnService->returnDeal($deal, $actor, $validated['reason']),
        );
    }
}
