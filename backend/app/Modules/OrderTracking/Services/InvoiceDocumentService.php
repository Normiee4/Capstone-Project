<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealItem;
use App\Models\OrderTracking\ItemSerial;
use App\Models\OrderTracking\PurchaseOrderItem;
use App\Models\OrderTracking\SalesInvoice;
use App\Modules\OrderTracking\Chain\AccountingTotalsCalculator;

/**
 * The data of a printable sales invoice, delivery receipt or warranty receipt
 * (v6.0). The page does the printing.
 */
class InvoiceDocumentService
{
    public const TYPES = ['sales-invoice', 'delivery-receipt', 'warranty-receipt'];

    private const ACTIVE_PO_STATUSES = ['generated', 'partially_received', 'received'];

    private const TAX_REMARKS = [
        'inclusive' => 'VAT INC',
        'zero-rated' => 'ZERO RATED',
        'exempt' => 'VAT EXEMPT',
    ];

    public function show(Deal $deal, string $type): ?array
    {
        $invoice = SalesInvoice::query()
            ->with(['deliveryReceipt', 'paymentMode', 'paymentTerm', 'vatType'])
            ->where('deal_id', $deal->deal_id)
            ->first();

        $exists = match ($type) {
            'sales-invoice' => $invoice?->document_type === 'si',
            'delivery-receipt' => $invoice?->deliveryReceipt !== null,
            'warranty-receipt' => $invoice?->document_type === 'wr',
            default => false,
        };

        if (! $exists) {
            return null;
        }

        $drNumber = $invoice->deliveryReceipt?->dr_number;
        $paymentMode = $invoice->paymentMode?->name;
        $terms = $invoice->paymentTerm?->name ?? $paymentMode;
        $withPrices = $type !== 'delivery-receipt';

        return [
            'document_type' => $type,
            'number' => $type === 'delivery-receipt' ? $drNumber : $invoice->invoice_number,
            'date' => $invoice->si_date->format('Y-m-d'),
            'invoice_number' => $invoice->invoice_number,
            'dr_number' => $drNumber,
            'deal_id' => $deal->deal_id,
            'deal_number' => $deal->deal_number,
            'sale_remark' => $this->saleRemark($deal, $invoice, $terms),
            'client' => [
                'name' => $deal->client_name,
                'contact' => $deal->client_contact,
                'phone' => $deal->client_phone,
                'email' => $deal->client_email,
                'address' => $deal->client_address,
                // Open Item 71: the TIN has no source yet.
                'tin' => null,
            ],
            'sales_agent' => $deal->sales_agent,
            'terms' => $terms,
            'payment_mode' => $paymentMode,
            'items' => $this->items($deal, $withPrices),
            'totals' => match ($type) {
                'sales-invoice' => $this->invoiceTotals($invoice),
                'warranty-receipt' => [
                    'grand_total' => $this->money($invoice->net),
                    'less_vat' => $this->money($invoice->vat_amount),
                    'payable' => $this->money($invoice->gross),
                    // FE-INVC-03: the print ends at the amount due Invoicing shows.
                    'withholding_amount' => $this->money($invoice->withholding_amount),
                    'amount_due' => $this->money($invoice->total),
                ],
                default => null,
            },
        ];
    }

    private function saleRemark(Deal $deal, SalesInvoice $invoice, ?string $terms): string
    {
        $dealNumber = preg_match('/\d+/', $deal->deal_number, $match) === 1
            ? $match[0]
            : $deal->deal_number;
        $taxType = self::TAX_REMARKS[$invoice->vatType?->name] ?? strtoupper((string) $invoice->vatType?->name);

        return 'D#'.$dealNumber.' '.$taxType.' - '.mb_strtoupper((string) $terms);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(Deal $deal, bool $withPrices): array
    {
        $items = $deal->items()->orderBy('deal_item_id')->get();
        $itemIds = $items->pluck('deal_item_id');

        $itemCodes = PurchaseOrderItem::query()
            ->with('product')
            ->whereIn('deal_item_id', $itemIds)
            ->whereHas('purchaseOrder', fn ($po) => $po->whereIn('status', self::ACTIVE_PO_STATUSES))
            ->orderBy('po_item_id')
            ->get()
            ->groupBy('deal_item_id')
            ->map(fn ($poItems) => $poItems->first()->product?->item_code);

        $serials = ItemSerial::query()
            ->join('receiving_report_items', 'receiving_report_items.rr_item_id', '=', 'item_serials.rr_item_id')
            ->join('receiving_reports', 'receiving_reports.rr_id', '=', 'receiving_report_items.rr_id')
            ->join('purchase_order_items', 'purchase_order_items.po_item_id', '=', 'receiving_report_items.po_item_id')
            ->where('receiving_reports.status', '!=', 'active')
            ->whereIn('purchase_order_items.deal_item_id', $itemIds)
            ->orderBy('item_serials.serial_number')
            ->get(['item_serials.serial_number', 'purchase_order_items.deal_item_id'])
            ->groupBy('deal_item_id')
            ->map(fn ($rows) => $rows->pluck('serial_number')->values()->all());

        return $items->values()->map(function (DealItem $item, int $index) use ($itemCodes, $serials, $withPrices): array {
            $line = [
                'line_no' => $index + 1,
                'item_code' => $itemCodes->get($item->deal_item_id),
                'description' => $item->product_name,
                'quantity' => (int) $item->quantity,
                'serials' => $serials->get($item->deal_item_id, []),
            ];

            if ($withPrices) {
                $unitCents = AccountingTotalsCalculator::moneyToCents((string) $item->unit_price) ?? 0;
                $line['unit_price'] = $this->cents($unitCents);
                $line['amount'] = $this->cents($unitCents * (int) $item->quantity);
            }

            return $line;
        })->all();
    }

    /**
     * @return array<string, string>
     */
    private function invoiceTotals(SalesInvoice $invoice): array
    {
        $vatType = $invoice->vatType?->name;

        return [
            'vatable_sales' => $vatType === 'inclusive' ? $this->money($invoice->net) : '0.00',
            'vat_amount' => $this->money($invoice->vat_amount),
            'zero_rated_sales' => $vatType === 'zero-rated' ? $this->money($invoice->gross) : '0.00',
            // Open Item 31: exempt sales cannot be issued yet.
            'vat_exempt_sales' => '0.00',
            'total_sales' => $this->money($invoice->gross),
            'less_vat' => $this->money($invoice->vat_amount),
            'net_of_vat' => $this->money($invoice->net),
            'withholding_amount' => $this->money($invoice->withholding_amount),
            'amount_due' => $this->money($invoice->total),
        ];
    }

    private function money(mixed $value): string
    {
        return $this->cents(AccountingTotalsCalculator::moneyToCents((string) $value) ?? 0);
    }

    private function cents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
