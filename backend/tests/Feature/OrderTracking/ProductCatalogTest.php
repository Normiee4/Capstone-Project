<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\Product;
use App\Models\OrderTracking\StageAssignment;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use CreatesCatalog;
    use RefreshDatabase;

    private const URL = '/api/v1/order-tracking/products';

    private const PRODUCT_KEYS = [
        'product_id', 'item_code', 'brand_id', 'category_id', 'description', 'cost_type', 'is_serialized',
        'is_bundle', 'reorder_limit', 'default_selling_price', 'quantity_on_hand', 'quantity_available',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    public function test_ac171_item_codes_are_generated_per_brand_and_category(): void
    {
        $first = $this->createProduct('KIN', 'RAM', 'Memory 8GB');
        $second = $this->createProduct('KIN', 'RAM', 'Solid drive');

        $this->assertSame(self::PRODUCT_KEYS, array_keys($first['product']));
        $this->assertSame('KINRAM-0001', $first['product']['item_code']);
        $this->assertSame('KINRAM-0002', $second['product']['item_code']);
        $this->assertSame(0, $first['product']['quantity_on_hand']);
        $this->assertSame([], $first['warnings']);
    }

    public function test_ac172_the_next_number_follows_the_highest_number_of_the_pair(): void
    {
        $this->product('Seventh', 'TSTGEN-0007');

        $this->assertSame('TSTGEN-0008', $this->createProduct('TST', 'GEN', 'Next')['product']['item_code']);
        $this->assertSame('TSTRAM-0001', $this->createProduct('TST', 'RAM', 'Other pair')['product']['item_code']);
    }

    public function test_ac172_no_code_is_issued_after_the_last_number(): void
    {
        $this->product('Last', 'TSTGEN-9999');

        $this->actingAs($this->purchasingEmployee(), 'sanctum')
            ->postJson(self::URL, $this->payload('TST', 'GEN', 'One too many'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');
        $this->assertDatabaseCount('products', 1);
    }

    public function test_ac173_brand_codes_come_from_the_table(): void
    {
        $this->brand('TRA', 'Transample One');
        $this->brand('TRX', 'Transample Two');

        $this->assertSame('TRAGEN-0001', $this->createProduct('TRA', 'GEN', 'One')['product']['item_code']);
        $this->assertSame('TRXGEN-0001', $this->createProduct('TRX', 'GEN', 'Two')['product']['item_code']);
    }

    public function test_ac174_bundles_have_their_own_prefix_and_count(): void
    {
        $bundle = $this->product('Bundle three', 'TSTGEN-B003');
        $bundle->is_bundle = true;
        $bundle->save();

        $created = $this->createProduct('TST', 'GEN', 'Bundle four', ['is_bundle' => true]);
        $this->assertSame('TSTGEN-B004', $created['product']['item_code']);
        $this->assertTrue($created['product']['is_bundle']);
        $this->assertSame('TSTGEN-0001', $this->createProduct('TST', 'GEN', 'Normal item')['product']['item_code']);
    }

    public function test_ac175_a_similar_product_gives_a_warning_but_is_created(): void
    {
        $this->createProduct('KIN', 'RAM', 'Fury  DDR4 8GB');

        $created = $this->createProduct('KIN', 'RAM', 'fury ddr4 8gb 3200');
        $this->assertSame('KINRAM-0002', $created['product']['item_code']);
        $this->assertCount(1, $created['warnings']);
        $this->assertSame(['code', 'message'], array_keys($created['warnings'][0]));
        $this->assertSame('similar_product', $created['warnings'][0]['code']);
        $this->assertStringContainsString('KINRAM-0001', $created['warnings'][0]['message']);

        $this->assertSame([], $this->createProduct('KIN', 'SSD', 'Fury DDR4 8GB')['warnings']);
    }

    public function test_ac176_item_code_and_stock_are_never_taken_from_a_request(): void
    {
        $product = $this->createProduct('KIN', 'RAM', 'Memory', [
            'item_code' => 'HACKED-0001',
            'quantity_on_hand' => 50,
        ])['product'];
        $this->assertSame('KINRAM-0001', $product['item_code']);
        $this->assertSame(0, $product['quantity_on_hand']);

        $this->actingAs($this->purchasingEmployee(), 'sanctum')
            ->patchJson(self::URL.'/'.$product['product_id'], [
                'description' => 'Renamed memory',
                'default_selling_price' => '1500.00',
                'item_code' => 'HACKED-0002',
                'quantity_on_hand' => 99,
                'brand_id' => $this->brand('OTH', 'Other')->brand_id,
                'is_bundle' => true,
            ])
            ->assertOk()
            ->assertJsonPath('description', 'Renamed memory')
            ->assertJsonPath('default_selling_price', '1500.00')
            ->assertJsonPath('item_code', 'KINRAM-0001')
            ->assertJsonPath('quantity_on_hand', 0)
            ->assertJsonPath('brand_id', $product['brand_id'])
            ->assertJsonPath('is_bundle', false);
    }

    public function test_ac178_catalog_access_is_limited(): void
    {
        $payload = $this->payload('KIN', 'RAM', 'Memory');
        $product = $this->product();

        $this->postJson(self::URL, $payload)->assertUnauthorized();
        $this->getJson(self::URL)->assertUnauthorized();

        $inventoryEmployee = $this->employee('inventory');
        $this->actingAs($inventoryEmployee, 'sanctum')->postJson(self::URL, $payload)->assertForbidden();
        $this->actingAs($inventoryEmployee, 'sanctum')
            ->patchJson(self::URL.'/'.$product->product_id, ['description' => 'Changed'])
            ->assertForbidden();
        $this->actingAs($inventoryEmployee, 'sanctum')->getJson(self::URL)->assertOk();

        $sales = $this->actor('employee');
        $this->actingAs($sales, 'sanctum')->postJson(self::URL, $payload)->assertForbidden();
        $this->actingAs($sales, 'sanctum')->getJson(self::URL)->assertForbidden();

        $this->assertDatabaseCount('products', 1);
        $this->assertSame('Catalog Widget', $product->refresh()->description);
    }

    public function test_product_input_is_validated(): void
    {
        $actor = $this->purchasingEmployee();

        foreach ([
            'brand_id' => 999999,
            'category_id' => null,
            'description' => '',
            'default_selling_price' => '-1',
            'reorder_limit' => -1,
        ] as $field => $value) {
            $this->actingAs($actor, 'sanctum')
                ->postJson(self::URL, [...$this->payload('KIN', 'RAM', 'Memory'), $field => $value])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }

        $this->assertDatabaseCount('products', 0);
    }

    public function test_products_can_be_searched(): void
    {
        $this->createProduct('KIN', 'RAM', 'Memory module');
        $this->createProduct('KIN', 'SSD', 'Solid drive');
        $actor = $this->purchasingEmployee();

        foreach (['q=memory', 'q=KINRAM', 'category_id='.$this->category('RAM')->category_id] as $query) {
            $this->actingAs($actor, 'sanctum')
                ->getJson(self::URL.'?'.$query)
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.item_code', 'KINRAM-0001')
                ->assertJsonPath('meta.total', 1);
        }
    }

    public function test_suggested_unit_cost_uses_the_latest_active_po(): void
    {
        $wanted = $this->supplier('Wanted supplier');
        $other = $this->supplier('Other supplier');
        $unused = $this->supplier('Unused supplier');
        $bought = $this->product('Bought item');
        $neverBought = $this->product('Never bought');
        $neverBought->default_selling_price = '999.00';
        $neverBought->save();

        $this->poCost($bought, $wanted->supplier_id, 'generated', '100.00');
        $this->poCost($bought, $wanted->supplier_id, 'received', '110.00');
        $this->poCost($bought, $other->supplier_id, 'generated', '120.00');
        $this->poCost($bought, $wanted->supplier_id, 'draft', '130.00');
        $this->poCost($bought, $wanted->supplier_id, 'cancelled', '140.00');

        $actor = $this->purchasingEmployee();
        $costs = fn (int $supplierId): array => array_column(
            $this->actingAs($actor, 'sanctum')
                ->getJson(self::URL.'?supplier_id='.$supplierId)
                ->assertOk()
                ->json('data'),
            'suggested_unit_cost',
            'product_id',
        );

        $this->assertSame('110.00', $costs($wanted->supplier_id)[$bought->product_id]);
        $this->assertSame('120.00', $costs($unused->supplier_id)[$bought->product_id]);
        $this->assertNull($costs($wanted->supplier_id)[$neverBought->product_id]);
    }

    public function test_brand_and_category_lookups_return_codes(): void
    {
        $this->brand('KIN', 'Kinsample');
        $this->category('RAM', 'Memory');
        $actor = $this->purchasingEmployee();

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/v1/order-tracking/lookups/brands')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Kinsample')
            ->assertJsonPath('data.0.code', 'KIN');
        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/v1/order-tracking/lookups/categories')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'RAM');
    }

    private function payload(string $brand, string $category, string $description): array
    {
        return [
            'brand_id' => $this->brand($brand, 'Brand '.$brand)->brand_id,
            'category_id' => $this->category($category, 'Category '.$category)->category_id,
            'description' => $description,
        ];
    }

    private function createProduct(string $brand, string $category, string $description, array $extra = []): array
    {
        return $this->actingAs($this->purchasingEmployee(), 'sanctum')
            ->postJson(self::URL, [...$this->payload($brand, $category, $description), ...$extra])
            ->assertCreated()
            ->json();
    }

    private function poCost(Product $product, int $supplierId, string $status, string $unitCost): void
    {
        $deal = Deal::create([
            'deal_number' => 'Catalog Deal '.uniqid(),
            'bitrix_client_ref' => 'catalog-client',
            'status' => 'active',
            'imported_at' => now(),
        ]);
        $deal->purchaseOrders()->create([
            'po_number' => 'PO-'.uniqid(),
            'source_type' => 'customer_order',
            'supplier_id' => $supplierId,
            'status' => $status,
        ])->items()->create([
            'product_id' => $product->product_id,
            'description' => $product->description,
            'quantity_ordered' => 1,
            'unit_cost' => $unitCost,
            'total' => $unitCost,
        ]);
    }

    private function purchasingEmployee(): User
    {
        return $this->employee('purchasing');
    }

    private function employee(string $stage): User
    {
        $user = $this->actor('employee');
        StageAssignment::create(['user_id' => $user->id, 'stage' => $stage]);

        return $user;
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }
}
