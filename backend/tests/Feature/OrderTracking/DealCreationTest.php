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
        $admin = $this->actor('super_admin');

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
        $admin = $this->actor('super_admin');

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

    public function test_post_deals_rejects_structural_errors_and_alias_keys(): void
    {
        $admin = $this->actor('super_admin');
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
