<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\User;
use App\Modules\OrderTracking\Services\AccountingApprovalService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountingApprovalController extends Controller
{
    public function __construct(private readonly AccountingApprovalService $accountingApprovalService)
    {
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
}
