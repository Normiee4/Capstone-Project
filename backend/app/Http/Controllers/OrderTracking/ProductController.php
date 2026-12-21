<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\ItemSerial;
use App\Models\OrderTracking\Product;
use App\Modules\OrderTracking\Services\CatalogAccess;
use App\Modules\OrderTracking\Services\ProductService;
use App\Modules\OrderTracking\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    use PaginatesJson;

    public function __construct(
        private readonly ProductService $productService,
        private readonly StockService $stockService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless(CatalogAccess::canRead($request->user()), 403);

        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'brand_id' => ['sometimes', 'integer'],
            'category_id' => ['sometimes', 'integer'],
            'supplier_id' => ['sometimes', 'integer'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $products = $this->productService->search($filters);
        $held = $this->stockService->heldForDeals(collect($products->items())->pluck('product_id')->all());

        $costs = isset($filters['supplier_id'])
            ? $this->productService->suggestedUnitCosts(
                collect($products->items())->pluck('product_id')->all(),
                (int) $filters['supplier_id'],
            )
            : null;

        return $this->paginated($products, fn (Product $product): array => [
            ...$this->shape($product, $held),
            ...($costs === null ? [] : ['suggested_unit_cost' => $costs[$product->product_id] ?? null]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(CatalogAccess::canWrite($request->user()), 403);

        $data = $request->validate([
            'brand_id' => ['required', 'integer', Rule::exists('brands', 'brand_id')->where('is_active', true)],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'category_id')->where('is_active', true)],
            'description' => ['required', 'string', 'max:255'],
            'is_bundle' => ['sometimes', 'boolean'],
            ...$this->optionalRules(),
        ]);

        $result = $this->productService->create($data);

        return response()->json([
            'product' => $this->shape($result['product'], []),
            'warnings' => $result['warnings'],
        ], 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        abort_unless(CatalogAccess::canWrite($request->user()), 403);

        $product->update($request->validate([
            'description' => ['sometimes', 'required', 'string', 'max:255'],
            ...$this->optionalRules(),
        ]));

        return response()->json($this->shape(
            $product,
            $this->stockService->heldForDeals([$product->product_id]),
        ));
    }

    public function units(Request $request, Product $product): JsonResponse
    {
        abort_unless(CatalogAccess::canRead($request->user()), 403);

        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $units = ItemSerial::query()
            ->with(['receivingReportItem.receivingReport', 'purchaseOrder', 'deal.stages'])
            ->whereHas('receivingReportItem', fn ($item) => $item
                ->final()
                ->whereHas('purchaseOrderItem', fn ($poItem) => $poItem->where('product_id', $product->product_id)))
            ->orderByDesc('serial_id')
            ->paginate((int) ($filters['per_page'] ?? 15));

        return $this->paginated($units, static function (ItemSerial $unit): array {
            $report = $unit->receivingReportItem->receivingReport;
            $delivered = in_array(
                $unit->deal?->stages->firstWhere('stage', 'delivery')?->status,
                ['ready', 'done'],
                true,
            );

            return [
                'serial_id' => $unit->serial_id,
                'serial_number' => $unit->serial_number,
                'rr_number' => $report->rr_number,
                'po_number' => $unit->purchaseOrder->po_number,
                'deal_id' => $unit->deal_id,
                'deal_number' => $unit->deal?->deal_number,
                'received_at' => $report->posted_at?->toISOString(),
                'status' => $delivered ? 'delivered' : 'in_stock',
            ];
        });
    }

    private function optionalRules(): array
    {
        return [
            'cost_type' => ['sometimes', 'nullable', 'string', 'max:50'],
            'is_serialized' => ['sometimes', 'boolean'],
            'reorder_limit' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
            'default_selling_price' => ['sometimes', 'nullable', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
        ];
    }

    /**
     * @param  array<int, int>  $held  units held for deals, by product_id
     */
    private function shape(Product $product, array $held): array
    {
        return [
            'product_id' => $product->product_id,
            'item_code' => $product->item_code,
            'brand_id' => $product->brand_id,
            'category_id' => $product->category_id,
            'description' => $product->description,
            'cost_type' => $product->cost_type,
            'is_serialized' => $product->is_serialized,
            'is_bundle' => $product->is_bundle,
            'reorder_limit' => $product->reorder_limit,
            'default_selling_price' => $product->default_selling_price,
            'quantity_on_hand' => $product->quantity_on_hand,
            'quantity_available' => max(0, $product->quantity_on_hand - ($held[$product->product_id] ?? 0)),
        ];
    }
}
