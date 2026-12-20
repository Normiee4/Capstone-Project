<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\StageAssignment;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use CreatesCatalog;
    use RefreshDatabase;

    private const URL = '/api/v1/order-tracking/suppliers';

    private const SUPPLIER_KEYS = [
        'supplier_id', 'supplier_code', 'name', 'address_1', 'address_2', 'phone', 'mobile',
        'contact_person_1', 'contact_person_2', 'email', 'tin', 'default_payment_term_id', 'default_ewt',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    public function test_ac177_supplier_codes_are_generated_in_order(): void
    {
        $actor = $this->employee('purchasing');

        $first = $this->actingAs($actor, 'sanctum')
            ->postJson(self::URL, ['name' => 'Sample Supplier One'])
            ->assertCreated()
            ->assertJsonPath('supplier_code', 'SU00000001')
            ->assertJsonPath('default_payment_term_id', null)
            ->assertJsonPath('default_ewt', false);
        $this->assertSame(self::SUPPLIER_KEYS, array_keys($first->json()));

        $this->actingAs($actor, 'sanctum')
            ->postJson(self::URL, ['name' => 'Sample Supplier Two', 'supplier_code' => 'SU99999999'])
            ->assertCreated()
            ->assertJsonPath('supplier_code', 'SU00000002');
    }

    public function test_ac178_supplier_access_is_limited(): void
    {
        $supplier = $this->supplier();

        $this->postJson(self::URL, ['name' => 'New'])->assertUnauthorized();

        $inventoryEmployee = $this->employee('inventory');
        $this->actingAs($inventoryEmployee, 'sanctum')->getJson(self::URL)->assertOk();
        $this->actingAs($inventoryEmployee, 'sanctum')->postJson(self::URL, ['name' => 'New'])->assertForbidden();
        $this->actingAs($inventoryEmployee, 'sanctum')
            ->patchJson(self::URL.'/'.$supplier->supplier_id, ['name' => 'Changed'])
            ->assertForbidden();

        $sales = $this->actor('employee');
        $this->actingAs($sales, 'sanctum')->postJson(self::URL, ['name' => 'New'])->assertForbidden();
        $this->actingAs($sales, 'sanctum')->getJson(self::URL)->assertForbidden();

        $this->assertDatabaseCount('suppliers', 1);
        $this->assertSame('Test Supplier', $supplier->refresh()->name);
    }

    public function test_supplier_details_can_be_edited_but_not_the_code(): void
    {
        $supplier = $this->supplier();

        $this->actingAs($this->employee('purchasing'), 'sanctum')
            ->patchJson(self::URL.'/'.$supplier->supplier_id, [
                'tin' => '000-000-000-000',
                'default_payment_term_id' => $this->supplierTerm('PREPAID'),
                'default_ewt' => true,
                'supplier_code' => 'SU99999999',
            ])
            ->assertOk()
            ->assertJsonPath('name', 'Test Supplier')
            ->assertJsonPath('tin', '000-000-000-000')
            ->assertJsonPath('default_payment_term_id', $this->supplierTerm('PREPAID'))
            ->assertJsonPath('default_ewt', true)
            ->assertJsonPath('supplier_code', $supplier->supplier_code);
    }

    public function test_supplier_input_is_validated(): void
    {
        $actor = $this->employee('purchasing');
        $clientTerm = DB::table('payment_terms')->where('type', 'client')->value('id');

        foreach (['name' => ' ', 'email' => 'not-an-email', 'default_payment_term_id' => $clientTerm] as $field => $value) {
            $this->actingAs($actor, 'sanctum')
                ->postJson(self::URL, ['name' => 'Valid name', $field => $value])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }

        $this->assertDatabaseCount('suppliers', 0);
    }

    public function test_suppliers_can_be_searched_by_code_or_name(): void
    {
        $this->supplier('Alpha Trading');
        $beta = $this->supplier('Beta Trading');
        $actor = $this->employee('purchasing');

        foreach (['beta', $beta->supplier_code] as $q) {
            $this->actingAs($actor, 'sanctum')
                ->getJson(self::URL.'?q='.$q)
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.supplier_id', $beta->supplier_id)
                ->assertJsonPath('meta.total', 1);
        }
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
