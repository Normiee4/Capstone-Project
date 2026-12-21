<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\SalesInvoice;
use App\Models\User;
use App\Modules\OrderTracking\Services\InvoiceService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvoiceController extends Controller
{
    private const SELECTIONS = [
        'payment_mode_id',
        'payment_term_id',
        'vat_type_id',
        'sale_category',
        'is_government',
    ];

    public function __construct(
        private readonly InvoiceService $invoiceService,
    ) {}

    public function preview(Request $request, Deal $deal): JsonResponse
    {
        $this->authorizeStage($request, $deal);

        $result = $this->invoiceService->preview($deal, $request->only(self::SELECTIONS));

        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result);
    }

    public function issue(Request $request, Deal $deal): JsonResponse
    {
        $this->authorizeStage($request, $deal);

        $validated = $request->validate([
            'document_type' => ['sometimes', 'string', Rule::in(['si', 'wr'])],
            // A warranty receipt's number is generated (v6.0).
            'invoice_number' => [
                'prohibited_if:document_type,wr',
                'required_unless:document_type,wr',
                'string',
                'max:100',
                Rule::unique('sales_invoices', 'invoice_number'),
            ],
            'si_date' => ['required', 'date_format:Y-m-d'],
        ]);
        $validated['document_type'] ??= 'si';

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $result = $this->invoiceService->issue(
            $deal,
            $actor,
            $validated,
            $request->only(self::SELECTIONS),
        );

        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result, 201);
    }

    private function authorizeStage(Request $request, Deal $deal): void
    {
        $invoiceStage = $deal->stages()
            ->where('stage', 'invoice')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_ACT, $invoiceStage), 403);

        $hasInvoice = SalesInvoice::query()
            ->where('deal_id', $deal->deal_id)
            ->exists();

        if (! $hasInvoice && ! in_array($invoiceStage->status, ['in_progress', 'partial'], true)) {
            abort(403);
        }
    }
}
