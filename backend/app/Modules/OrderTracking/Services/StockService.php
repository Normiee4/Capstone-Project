<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\Product;
use App\Models\OrderTracking\ReceivingReportItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class StockService
{
    /**
     * Call inside the transaction that makes the receiving report final.
     *
     * @param  array<int, int>  $quantities  by product_id
     */
    public function add(array $quantities): void
    {
        foreach ($this->lockProducts($quantities) as $product) {
            $product->quantity_on_hand += $quantities[$product->product_id];
            $product->save();
        }
    }

    /**
     * Call inside the transaction that confirms the delivery.
     */
    public function removeForDeal(Deal $deal): void
    {
        $quantities = $this->byProduct(
            $this->received()->where('purchase_orders.deal_id', $deal->deal_id),
        );

        foreach ($this->lockProducts($quantities) as $product) {
            $product->quantity_on_hand = max(0, $product->quantity_on_hand - $quantities[$product->product_id]);
            $product->save();
        }
    }

    /**
     * Units in stock that were bought for deals still waiting for delivery.
     *
     * @param  list<int>  $productIds
     * @return array<int, int> by product_id
     */
    public function heldForDeals(array $productIds): array
    {
        return $this->byProduct($this->received()
            ->join('deals', 'deals.deal_id', '=', 'purchase_orders.deal_id')
            ->where('deals.status', '!=', 'cancelled')
            ->whereIn('purchase_order_items.product_id', $productIds)
            ->whereNotExists(fn ($query) => $query->from('deal_stages')
                ->whereColumn('deal_stages.deal_id', 'deals.deal_id')
                ->where('deal_stages.stage', 'delivery')
                // A confirmed delivery is ready until the deal is moved (v6.0).
                ->whereIn('deal_stages.status', ['ready', 'done'])));
    }

    private function received(): Builder
    {
        return ReceivingReportItem::query()
            ->final()
            ->join('purchase_order_items', 'purchase_order_items.po_item_id', '=', 'receiving_report_items.po_item_id')
            ->join('purchase_orders', 'purchase_orders.po_id', '=', 'purchase_order_items.po_id')
            ->whereNotNull('purchase_order_items.product_id');
    }

    /**
     * @return array<int, int>
     */
    private function byProduct(Builder $received): array
    {
        return $received
            ->groupBy('purchase_order_items.product_id')
            ->selectRaw('purchase_order_items.product_id, sum(receiving_report_items.quantity_received) as quantity')
            ->pluck('quantity', 'product_id')
            ->map(static fn ($quantity): int => (int) $quantity)
            ->all();
    }

    /**
     * Always in the same order, so two transactions can't wait for each other.
     */
    private function lockProducts(array $quantities): Collection
    {
        return Product::query()
            ->whereIn('product_id', array_keys($quantities))
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get();
    }
}
