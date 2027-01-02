<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\ImportFailure;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DealCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    public function test_post_deals_requires_authentication(): void
    {
        $this->postJson('/api/v1/order-tracking/deals', $this->payload())
            ->assertUnauthorized();
    }

    public function test_post_deals_requires_tracking_import_retry_permission(): void
    {
        $employee = $this->actor('employee');

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/order-tracking/deals', $this->payload())
            ->assertForbidden();

        $head = $this->actor('dept_head');
        $this->actingAs($head, 'sanctum')
            ->postJson('/api/v1/order-tracking/deals', $this->payload())
            ->assertCreated();
    }

    public function test_post_deals_creates_a_synthetic_deal_with_detail_shape(): void
    {
        $admin = $this->actor('dept_head');

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/order-tracking/deals', $this->payload())
            ->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'deal_number',
                    'bitrix_deal_id',
                    'bitrix_client_ref',
                    'status',
                    'overall_status',
                    'imported_at',
                    'sales_owner_user_id',
                    'items',
                    'stages',
                    'accounting_review',
                ],
            ]);

        $deal = Deal::query()->firstOrFail();
        $this->assertSame($deal->deal_id, $response->json('data.id'));
        $this->assertSame('Deal #52837', $response->json('data.deal_number'));
        $this->assertSame('synthetic-deal-001', $response->json('data.bitrix_deal_id'));
        $this->assertSame('active', $response->json('data.overall_status'));
        $this->assertSame('done', $deal->stages()->where('stage', 'lead_crm')->value('status'));
        $this->assertSame('in_progress', $deal->stages()->where('stage', 'accounting')->value('status'));
        $this->assertSame(8, $deal->stages()->count());
        $this->assertDatabaseHas('stage_events', [
            'deal_id' => $deal->deal_id,
            'stage' => 'lead_crm',
            'event_type' => 'deal.imported',
        ]);
    }

    public function test_post_deals_records_a_business_chain_failure_in_import_failures(): void
    {
        $payload = $this->payload();
        $payload['items'][0]['quantity'] = 0;
        $admin = $this->actor('dept_head');

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/order-tracking/deals', $payload)
            ->assertUnprocessable()
            ->assertJsonStructure([
                'message',
                'failure' => [
                    'import_failure_id',
                    'bitrix_deal_id',
                    'deal_number',
                    'failed_check',
                    'reason',
                    'status',
                    'attempts',
                    'last_attempt_at',
                ],
            ]);

        $failure = ImportFailure::query()->sole();
        $this->assertSame('ItemLines', $failure->failed_check);
        $this->assertSame($failure->import_failure_id, $response->json('failure.import_failure_id'));
        $this->assertSame('needs_fixing', $response->json('failure.status'));
        $this->assertSame(0, Deal::count());
        $this->assertSame(0, DealStage::count());
        $this->assertDatabaseHas('stage_events', [
            'deal_id' => null,
            'stage' => 'lead_crm',
            'event_type' => 'check.failed',
        ]);
        $this->assertSame(1, StageEvent::query()->where('event_type', 'check.failed')->count());
    }

    public function test_post_deals_records_a_blank_product_name_as_an_item_lines_failure(): void
    {
        $payload = $this->payload();
        $payload['items'][0]['product_name'] = '';
        $admin = $this->actor('dept_head');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/order-tracking/deals', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('failure.failed_check', 'ItemLines')
            ->assertJsonPath('failure.reason', 'Each item must have a valid product name, quantity, and unit price.');

        $this->assertSame(1, ImportFailure::count());
        $this->assertSame(0, Deal::count());
    }

    public function test_post_deals_rejects_structural_errors_and_alias_keys(): void
    {
        $admin = $this->actor('dept_head');
        $payload = $this->payload();
        unset($payload['deal_number']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/order-tracking/deals', $payload)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors']);
        $this->assertSame(0, ImportFailure::count());

        $aliased = $this->payload();
        $aliased['stage'] = 'Deal won';
        $aliased['items'][0]['selling_price'] = 150.25;

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/order-tracking/deals', $aliased)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors']);
        $this->assertSame(0, Deal::count());
        $this->assertSame(0, ImportFailure::count());
    }

    public function test_post_deals_rejects_mysql_over_limit_values_without_writes(): void
    {
        $admin = $this->actor('dept_head');
        $cases = [
            ['bitrix_deal_id', 'bitrix_deal_id', str_repeat('a', 51)],
            ['deal_number', 'deal_number', str_repeat('d', 101)],
            ['bitrix_client_ref', 'bitrix_client_ref', str_repeat('c', 101)],
            ['items[].product_name', 'items.0.product_name', str_repeat('p', 256)],
            ['items[].quantity', 'items.0.quantity', 4294967296],
            ['items[].unit_price', 'items.0.unit_price', '10000000000000.00'],
            ['items[].unit_price', 'items.0.unit_price', '9999999999999.999'],
        ];

        foreach ($cases as [$fieldLabel, $errorField, $value]) {
            $payload = $this->payload();

            if (str_starts_with($fieldLabel, 'items[].')) {
                $itemField = substr($fieldLabel, 8);
                $payload['items'][0][$itemField] = $value;
            } else {
                $payload[$fieldLabel] = $value;
            }

            $this->actingAs($admin, 'sanctum')
                ->postJson('/api/v1/order-tracking/deals', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($errorField);

            $this->assertSame(0, Deal::count(), "Deal written for over-limit {$fieldLabel}");
            $this->assertSame(0, ImportFailure::count(), "Import failure written for over-limit {$fieldLabel}");
            $this->assertSame(0, DealStage::count(), "Deal stage written for over-limit {$fieldLabel}");
            $this->assertSame(0, StageEvent::count(), "Stage event written for over-limit {$fieldLabel}");
            $this->assertDatabaseCount('deal_items', 0);
        }
    }

    public function test_post_deals_accepts_values_at_mysql_field_limits(): void
    {
        $admin = $this->actor('dept_head');
        $payload = $this->payload();
        $payload['bitrix_deal_id'] = str_repeat('b', 50);
        $payload['deal_number'] = str_repeat('n', 100);
        $payload['bitrix_client_ref'] = str_repeat('r', 100);
        $payload['items'][0]['product_name'] = str_repeat('p', 255);
        $payload['items'][0]['quantity'] = 4294967295;
        $payload['items'][0]['unit_price'] = '9999999999999.99';

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/order-tracking/deals', $payload)
            ->assertCreated();

        $this->assertSame(1, Deal::count());
        $this->assertDatabaseCount('deal_items', 1);
        $this->assertDatabaseCount('deal_stages', 8);
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function payload(): array
    {
        return [
            'bitrix_deal_id' => 'synthetic-deal-001',
            'deal_number' => 'Deal #52837',
            'bitrix_client_ref' => 'synthetic-client-001',
            'stage_name' => 'Deal won',
            'client_exists' => true,
            'items' => [
                [
                    'product_name' => 'Synthetic Router',
                    'quantity' => 2,
                    'unit_price' => '150.25',
                ],
            ],
        ];
    }
}
