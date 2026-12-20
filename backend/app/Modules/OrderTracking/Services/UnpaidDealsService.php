<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\SalesInvoice;
use Illuminate\Database\Eloquent\Builder;

class UnpaidDealsService
{
    /**
     * The client's other invoiced deals that are still open and not fully collected.
     *
     * @return array<int, array{deal_id: int, deal_number: string, invoice_number: string, si_date: string, total: string}>
     */
    public function forClientOf(Deal $deal): array
    {
        return SalesInvoice::query()
            ->with('deal')
            ->where('status', 'issued')
            ->whereHas('deal', fn (Builder $other) => $other
                ->where('bitrix_client_ref', $deal->bitrix_client_ref)
                ->whereKeyNot($deal->deal_id)
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->whereDoesntHave('stages', fn (Builder $stages) => $stages
                    ->where('stage', 'collection')
                    ->where('status', 'done')))
            ->orderBy('si_date')
            ->orderBy('invoice_id')
            ->get()
            ->map(fn (SalesInvoice $invoice): array => [
                'deal_id' => $invoice->deal_id,
                'deal_number' => $invoice->deal->deal_number,
                'invoice_number' => $invoice->invoice_number,
                'si_date' => $invoice->si_date->format('Y-m-d'),
                'total' => (string) $invoice->total,
            ])
            ->all();
    }
}
