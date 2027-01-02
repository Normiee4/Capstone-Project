<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\User;
use App\Modules\OrderTracking\Services\CollectionService;
use App\Modules\OrderTracking\Services\CsvDownload;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class CollectionController extends Controller
{
    public function __construct(
        private readonly CollectionService $collectionService,
    ) {}

    public function recordPayment(Request $request, Deal $deal): JsonResponse
    {
        $actor = $this->authorizeStage($request, $deal);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'payment_mode_id' => ['required', 'integer', Rule::exists('payment_modes', 'id')->where('is_active', true)],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.self::businessToday()],
            'collection_receipt_number' => ['nullable', 'string', 'max:100'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'bank' => ['nullable', 'string', 'max:100'],
            'approval_code' => ['nullable', 'string', 'max:100'],
            'card_term' => ['nullable', 'string', 'max:50'],
            'cheque_date' => ['nullable', 'date_format:Y-m-d'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->collectionService->recordPayment($deal, $actor, $validated);

        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result, 201);
    }

    public function record2307(Request $request, Deal $deal): JsonResponse
    {
        $actor = $this->authorizeStage($request, $deal);

        $validated = $request->validate([
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.self::businessToday()],
        ]);

        $result = $this->collectionService->record2307($deal, $actor, $validated['received_on']);

        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result['collection']);
    }

    public function show(Deal $deal): JsonResponse
    {
        $collection = $this->collectionService->show($deal);
        abort_if($collection === null, 404);

        return response()->json($collection);
    }

    public function unpaidReport(Request $request): JsonResponse|Response
    {
        $validated = $request->validate([
            'as_of' => ['nullable', 'date_format:Y-m-d'],
            'format' => ['nullable', Rule::in(['json', 'csv'])],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $asOf = $validated['as_of'] ?? now()->format('Y-m-d');

        $rows = $this->collectionService->unpaidReport($actor, $asOf);
        if (($validated['format'] ?? 'json') === 'csv') {
            return CsvDownload::make("unpaid-report-{$asOf}.csv", $rows);
        }

        return response()->json(['as_of' => $asOf, 'data' => $rows]);
    }

    private function authorizeStage(Request $request, Deal $deal): User
    {
        $stage = $deal->stages()->where('stage', 'collection')->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_ACT, $stage), 403);
        // The stage must be in_progress too; CollectionService checks that after its
        // checks, so a missing invoice or a second 2307 answers with the check's 422.

        return $actor;
    }

    // The app clock is UTC; staff work in Manila, where the date turns over 8 hours earlier.
    private static function businessToday(): string
    {
        return now('Asia/Manila')->toDateString();
    }
}
