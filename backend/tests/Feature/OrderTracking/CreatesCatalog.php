<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Brand;
use App\Models\OrderTracking\Category;
use App\Models\OrderTracking\PaymentTerm;
use App\Models\OrderTracking\Product;
use App\Models\OrderTracking\Supplier;

trait CreatesCatalog
{
    private int $catalogSequence = 0;

    private function brand(string $code = 'TST', string $name = 'Test Brand'): Brand
    {
        return Brand::firstOrCreate(['code' => $code], ['name' => $name]);
    }

    private function category(string $code = 'GEN', string $name = 'General'): Category
    {
        return Category::firstOrCreate(['code' => $code], ['name' => $name]);
    }

    private function product(string $description = 'Catalog Widget', ?string $itemCode = null): Product
    {
        $product = new Product(['description' => $description]);
        $product->brand_id = $this->brand()->brand_id;
        $product->category_id = $this->category()->category_id;
        $product->item_code = $itemCode ?? sprintf('TSTGEN-%04d', ++$this->catalogSequence);
        $product->save();

        return $product;
    }

    private function supplier(string $name = 'Test Supplier', array $attributes = []): Supplier
    {
        $supplier = new Supplier(['name' => $name, ...$attributes]);
        $supplier->supplier_code = sprintf('SU%08d', ++$this->catalogSequence);
        $supplier->save();

        return $supplier;
    }

    private function supplierTerm(string $name): int
    {
        return (int) PaymentTerm::where('type', 'supplier')->where('name', $name)->firstOrFail()->id;
    }
}
