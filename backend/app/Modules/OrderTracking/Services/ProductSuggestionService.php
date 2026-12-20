<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\OrderTracking\DealItem;
use App\Models\OrderTracking\Product;
use App\Models\OrderTracking\PurchaseOrderItem;
use Illuminate\Support\Collection;

/** Bitrix24 items are free text, so this only suggests. The employee confirms the product on the PO. */
class ProductSuggestionService
{
    /**
     * @param  Collection<int, DealItem>  $items
     * @return array<int, array{product_id: int, item_code: string, description: string}> by deal_item_id
     */
    public function forItems(Collection $items): array
    {
        if ($items->isEmpty()) {
            return [];
        }

        $names = $items->pluck('product_name')->unique()->values()->all();

        $used = PurchaseOrderItem::query()
            ->with('product')
            ->join('deal_items', 'deal_items.deal_item_id', '=', 'purchase_order_items.deal_item_id')
            ->whereIn('deal_items.product_name', $names)
            ->whereNotNull('purchase_order_items.product_id')
            ->orderBy('purchase_order_items.po_item_id')
            ->get(['purchase_order_items.*', 'deal_items.product_name'])
            ->mapWithKeys(fn (PurchaseOrderItem $line) => [$this->key($line->product_name) => $line->product]);

        // shortcut: compares the whole catalog, store a normalized description when it grows to many thousands.
        $wanted = array_flip(array_map($this->key(...), $names));
        $same = Product::query()
            ->get(['product_id', 'item_code', 'description'])
            ->groupBy(fn (Product $product) => $this->key($product->description))
            ->intersectByKeys($wanted)
            ->filter(fn (Collection $products) => $products->count() === 1)
            ->map(fn (Collection $products) => $products->first());

        return $items
            ->mapWithKeys(function (DealItem $item) use ($used, $same): array {
                $key = $this->key($item->product_name);

                return [$item->deal_item_id => $used->get($key) ?? $same->get($key)];
            })
            ->filter()
            ->map(fn (Product $product) => $product->only(['product_id', 'item_code', 'description']))
            ->all();
    }

    private function key(string $name): string
    {
        return mb_strtolower(TextSanitizer::sanitize($name));
    }
}
