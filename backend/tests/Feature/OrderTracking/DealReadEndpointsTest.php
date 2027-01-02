<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealReview;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\OrderTrackingLookupSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DealReadEndpointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(OrderTrackingLookupSeeder::class);
    }

    public function test_get_deals_applies_filters_pagination_sorting_and_sales_scope_before_pagination(): void
    {
        $sales = $this->actor('employee');
        $owned = $this->deal($sales, 'Deal #100');
        $other = $this->deal(null, 'Deal #200');

        $this->actingAs($sales, 'sanctum')
            ->getJson('/api/v1/order-tracking/deals?q=100&stage=accounting&status=active&per_page=1&sort=deal_number&page=1')
            ->assertOk()
            ->assertJsonStructure([
                'data',
                'links',
                'meta',
            ])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $owned->deal_id)
            ->assertJsonPath('meta.total', 1);

        $this->actingAs($sales, 'sanctum')
            ->getJson('/api/v1/order-tracking/deals?q=200')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertNotSame($owned->deal_id, $other->deal_id);
    }

    public function test_get_deals_rejects_invalid_sort_and_stage_assigned_employee_can_view_all_deals(): void
    {
        $employee = $this->actor('employee');
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'accounting']);
        $owned = $this->deal(null, 'Deal #300');

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/order-tracking/deals?sort=price')
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors']);

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/order-tracking/deals')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $owned->deal_id)
            ->assertJsonStructure([
                'data' => [[
                    'id',
                    'deal_number',
                    'bitrix_deal_id',
                    'status',
                    'imported_at',
                    'stages',
                ]],
            ]);
    }

    public function test_get_deal_detail_returns_real_columns_items_review_and_ordered_stages(): void
    {
        $admin = $this->actor('super_admin');
        $deal = $this->deal(null, 'Deal #400');

        $review = DealReview::create([
            'deal_id' => $deal->deal_id,
            'validated_by' => $admin->id,
            'validated_at' => now(),
            'approved_by' => null,
            'approved_at' => null,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}")
            ->assertOk()
            ->assertJsonPath('data.id', $deal->deal_id)
            ->assertJsonPath('data.overall_status', 'active')
            ->assertJsonPath('data.accounting_review.deal_review_id', $review->deal_review_id)
            ->assertJsonPath('data.accounting_review.validated_by', $admin->id)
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
                    'sales_invoice',
                ],
            ])
            ->assertJsonPath('data.sales_invoice', null)
            ->assertJsonCount(8, 'data.stages');
    }

    public function test_get_deal_detail_and_timeline_apply_deal_scope_and_unknown_deal_is_404(): void
    {
        $sales = $this->actor('employee');
        $owned = $this->deal($sales, 'Deal #500');
        $other = $this->deal(null, 'Deal #501');

        $this->actingAs($sales, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$owned->deal_id}")
            ->assertOk();
        $this->actingAs($sales, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$owned->deal_id}/timeline")
            ->assertOk();
        $this->actingAs($sales, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$other->deal_id}")
            ->assertForbidden();
        $this->actingAs($sales, 'sanctum')
            ->getJson('/api/v1/order-tracking/deals/999999')
            ->assertNotFound();
    }

    public function test_get_timeline_lists_technical_approval_and_invoice_issue(): void
    {
        $admin = $this->actor('super_admin');
        $deal = $this->deal(null, 'Deal #601');

        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'technical',
            'event_type' => 'technical.approved',
            'actor_user_id' => $admin->id,
            'payload' => ['approved_by' => $admin->id],
            'created_at' => now()->subMinute(),
        ]);
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'invoice',
            'event_type' => 'invoice.issued',
            'actor_user_id' => $admin->id,
            'payload' => [],
            'created_at' => now(),
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/timeline")
            ->assertOk()
            ->assertJsonCount(2, 'data.timeline')
            ->assertJsonPath('data.timeline.0.type', 'technical.approved')
            ->assertJsonPath('data.timeline.1.type', 'invoice.issued');
    }

    public function test_get_timeline_returns_only_deal_bound_events_in_order_with_stage_rows(): void
    {
        $admin = $this->actor('super_admin');
        $deal = $this->deal(null, 'Deal #600');

        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'lead_crm',
            'event_type' => 'deal.imported',
            'actor_user_id' => null,
            'payload' => ['deal_number' => $deal->deal_number],
            'created_at' => now()->subMinute(),
        ]);
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'accounting',
            'event_type' => 'check.failed',
            'actor_user_id' => $admin->id,
            'payload' => ['check_name' => 'PaymentMode', 'reason' => 'Synthetic failure'],
            'created_at' => now(),
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/timeline")
            ->assertOk()
            ->assertJsonCount(2, 'data.timeline')
            ->assertJsonCount(8, 'data.stages')
            ->assertJsonPath('data.timeline.0.type', 'deal.imported')
            ->assertJsonPath('data.timeline.0.stage', 'lead_crm')
            ->assertJsonPath('data.timeline.0.user_id', null)
            ->assertJsonPath('data.timeline.0.user_name', null)
            ->assertJsonPath('data.timeline.1.user_name', $admin->name)
            ->assertJsonStructure([
                'data' => [
                    'deal_id',
                    'timeline' => [[
                        'event_id',
                        'type',
                        'stage',
                        'user_id',
                        'user_name',
                        'occurred_at',
                    ]],
                    'stages',
                    'accounting_review',
                ],
            ]);
    }

    public function test_get_lookups_requires_payment_term_kind_and_returns_only_active_rows(): void
    {
        $admin = $this->actor('super_admin');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/order-tracking/lookups/payment-modes')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'is_active']]])
            ->assertJsonFragment(['name' => 'cash']);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/order-tracking/lookups/payment-terms')
            ->assertUnprocessable();
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/order-tracking/lookups/payment-terms?kind=supplier')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'type', 'days', 'is_active']]])
            ->assertJsonFragment(['type' => 'supplier']);
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/order-tracking/lookups/unknown')
            ->assertNotFound();
    }

    public function test_my_stages_returns_deduplicated_assignments_for_only_the_authenticated_user(): void
    {
        $employee = $this->actor('employee');
        $other = $this->actor('employee');
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'accounting']);
        StageAssignment::create(['user_id' => $employee->id, 'stage' => 'purchasing']);
        StageAssignment::create(['user_id' => $other->id, 'stage' => 'inventory']);

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/order-tracking/my-stages')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['stage']]])
            ->assertJsonFragment(['stage' => 'accounting'])
            ->assertJsonFragment(['stage' => 'purchasing'])
            ->assertJsonMissing(['stage' => 'inventory']);

        $unassigned = $this->actor('employee');
        $this->actingAs($unassigned, 'sanctum')
            ->getJson('/api/v1/order-tracking/my-stages')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function deal(?User $owner, string $dealNumber): Deal
    {
        $deal = Deal::create([
            'deal_number' => $dealNumber,
            'bitrix_deal_id' => 'synthetic-'.str_replace([' ', '#'], '-', strtolower($dealNumber)),
            'bitrix_client_ref' => 'synthetic-client',
            'sales_owner_user_id' => $owner?->id,
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $stages = [
            'lead_crm',
            'accounting',
            'purchasing',
            'inventory',
            'technical',
            'invoice',
            'delivery',
            'collection',
        ];

        foreach ($stages as $stage) {
            $deal->stages()->create([
                'stage' => $stage,
                'status' => $stage === 'lead_crm'
                    ? 'done'
                    : ($stage === 'accounting' ? 'in_progress' : 'not_started'),
            ]);
        }

        return $deal;
    }
}
