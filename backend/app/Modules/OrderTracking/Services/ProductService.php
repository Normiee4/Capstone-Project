<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\OrderTracking\Brand;
use App\Models\OrderTracking\Category;
use App\Models\OrderTracking\Product;
use App\Models\OrderTracking\PurchaseOrderItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function search(array $filters): LengthAwarePaginator
    {
        return Product::query()
            ->when($filters['q'] ?? null, fn (Builder $query, string $q) => $query
                ->where(fn (Builder $match) => $match
                    ->where('item_code', 'like', '%'.$q.'%')
                    ->orWhere('description', 'like', '%'.$q.'%')))
            ->when($filters['brand_id'] ?? null, fn (Builder $query, $id) => $query->where('brand_id', $id))
            ->when($filters['category_id'] ?? null, fn (Builder $query, $id) => $query->where('category_id', $id))
            ->orderBy('item_code')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    /**
     * @return array{product: Product, warnings: list<array{code: string, message: string}>}
     */
    public function create(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            // Locking the brand makes simultaneous creations for it wait for
            // each other, so two products can never get the same number.
            $brand = Brand::query()->lockForUpdate()->findOrFail($data['brand_id']);
            $category = Category::query()->findOrFail($data['category_id']);
            $isBundle = (bool) ($data['is_bundle'] ?? false);

            $warnings = $this->similarProductWarnings($brand, $category, $data['description']);

            $product = new Product($data);
            $product->brand_id = $brand->brand_id;
            $product->category_id = $category->category_id;
            $product->is_bundle = $isBundle;
            $product->item_code = $this->nextItemCode($brand, $category, $isBundle);
            $product->save();

            return ['product' => $product, 'warnings' => $warnings];
        });
    }

    /**
     * The cost on the latest active PO for each product, preferring the given
     * supplier. It is never taken from a selling price.
     *
     * @param  list<int>  $productIds
     * @return array<int, string>
     */
    public function suggestedUnitCosts(array $productIds, int $supplierId): array
    {
        $costs = [];
        $fromSupplier = [];

        $rows = PurchaseOrderItem::query()
            ->join('purchase_orders', 'purchase_orders.po_id', '=', 'purchase_order_items.po_id')
            ->whereIn('purchase_order_items.product_id', $productIds)
            ->whereIn('purchase_orders.status', ['generated', 'partially_received', 'received'])
            ->orderByDesc('purchase_order_items.po_item_id')
            ->get(['purchase_order_items.product_id', 'purchase_order_items.unit_cost', 'purchase_orders.supplier_id']);

        foreach ($rows as $row) {
            $productId = (int) $row->product_id;
            $costs[$productId] ??= (string) $row->unit_cost;
            if ((int) $row->supplier_id === $supplierId) {
                $fromSupplier[$productId] ??= (string) $row->unit_cost;
            }
        }

        return array_replace($costs, $fromSupplier);
    }

    private function nextItemCode(Brand $brand, Category $category, bool $isBundle): string
    {
        $prefix = $brand->code.$category->code.($isBundle ? '-B' : '-');
        $digits = $isBundle ? 3 : 4;

        // The digits are zero-padded, so the highest code is also the highest number.
        $highest = (string) Product::query()
            ->where('brand_id', $brand->brand_id)
            ->where('category_id', $category->category_id)
            ->where('is_bundle', $isBundle)
            ->max('item_code');
        $next = (int) substr($highest, -$digits) + 1;

        if ($next >= 10 ** $digits) {
            throw ValidationException::withMessages([
                'category_id' => 'There are no item codes left for this brand and category.',
            ]);
        }

        return $prefix.str_pad((string) $next, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * @return list<array{code: string, message: string}>
     */
    private function similarProductWarnings(Brand $brand, Category $category, string $description): array
    {
        $wanted = mb_strtolower(TextSanitizer::sanitize($description));

        $codes = Product::query()
            ->where('brand_id', $brand->brand_id)
            ->where('category_id', $category->category_id)
            ->orderBy('item_code')
            ->get(['item_code', 'description'])
            ->filter(function (Product $product) use ($wanted): bool {
                $existing = mb_strtolower(TextSanitizer::sanitize($product->description));

                return str_contains($existing, $wanted) || str_contains($wanted, $existing);
            })
            ->pluck('item_code');

        return $codes->isEmpty() ? [] : [[
            'code' => 'similar_product',
            'message' => 'Similar products already exist: '.$codes->implode(', ').'.',
        ]];
    }
}
