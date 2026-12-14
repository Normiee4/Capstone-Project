<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\ImportFailure;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use App\Modules\OrderTracking\Services\DealImportService;
use App\Modules\OrderTracking\Services\DealSource;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class DealImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    public function test_it_imports_a_deal_and_initializes_every_stage(): void
    {
        $deal = app(DealImportService::class)->import($this->payload());

        $this->assertInstanceOf(Deal::class, $deal);
        $this->assertSame('Deal #52837', $deal->deal_number);
        $this->assertSame(1, $deal->items()->count());
        $stages = [
            'accounting' => 'in_progress',
            'collection' => 'not_started',
            'delivery' => 'not_started',
            'inventory' => 'not_started',
            'invoice' => 'not_started',
            'lead_crm' => 'done',
            'purchasing' => 'not_started',
            'technical' => 'not_started',
        ];
        $actualStages = $deal->stages()->orderBy('stage')->pluck('status', 'stage')->all();
        ksort($stages);
        ksort($actualStages);
        $this->assertSame($stages, $actualStages);
        $this->assertDatabaseHas('stage_events', [
            'deal_id' => $deal->deal_id,
            'stage' => 'lead_crm',
            'event_type' => 'deal.imported',
        ]);
    }

    public function test_missing_product_name_is_a_failed_item_lines_check_without_partial_import(): void
    {
        $payload = $this->payload();
        unset($payload['items'][0]['product_name']);

        $failure = app(DealImportService::class)->import($payload);

        $this->assertInstanceOf(ImportFailure::class, $failure);
        $this->assertSame('ItemLines', $failure->failed_check);
        $this->assertSame(0, Deal::count());
        $this->assertSame(0, DealStage::count());
        $this->assertDatabaseHas('stage_events', [
            'deal_id' => null,
            'stage' => 'lead_crm',
            'event_type' => 'check.failed',
        ]);
        $this->assertSame((string) $failure->import_failure_id, (string) data_get(
            StageEvent::query()->where('event_type', 'check.failed')->firstOrFail()->payload,
            'import_failure_id',
        ));
    }

    public function test_blank_product_name_precedes_fractional_quantity_failure(): void
    {
        $payload = $this->payload();
        $payload['items'][0]['product_name'] = '   ';
        $payload['items'][0]['quantity'] = 1.5;

        $failure = app(DealImportService::class)->import($payload);

        $this->assertInstanceOf(ImportFailure::class, $failure);
        $this->assertSame('ItemLines', $failure->failed_check);
        $this->assertSame(
            'Each item must have a valid product name, quantity, and unit price.',
            $failure->reason,
        );
    }

    public function test_an_earlier_fractional_quantity_precedes_a_later_blank_product_name(): void
    {
        $payload = $this->payload();
        $payload['items'][0]['quantity'] = 1.5;
        $payload['items'][] = [
            'product_name' => '   ',
            'quantity' => 1,
            'unit_price' => 150.25,
        ];

        $failure = app(DealImportService::class)->import($payload);

        $this->assertInstanceOf(ImportFailure::class, $failure);
        $this->assertSame('ItemLines', $failure->failed_check);
        $this->assertSame('Item quantity must be a whole number above zero.', $failure->reason);
    }

    public function test_nullable_stage_event_deal_id_retains_its_foreign_key_and_is_limited_to_failed_imports(): void
    {
        $foreignKeys = Schema::getForeignKeys('stage_events');
        $this->assertTrue(collect($foreignKeys)->contains(
            fn (array $foreignKey) => $foreignKey['columns'] === ['deal_id']
                && $foreignKey['foreign_table'] === 'deals'
                && $foreignKey['foreign_columns'] === ['deal_id'],
        ));

        try {
            StageEvent::create([
                'deal_id' => null,
                'stage' => 'invoice',
                'event_type' => 'check.failed',
            ]);
            $this->fail('A null deal id is only valid for a failed Lead CRM import.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                'A stage event without a deal is only valid for a failed Lead CRM import.',
                $exception->getMessage(),
            );
        }

        $this->expectException(QueryException::class);
        StageEvent::create([
            'deal_id' => 999999,
            'stage' => 'lead_crm',
            'event_type' => 'deal.imported',
        ]);
    }

    public function test_duplicate_bitrix_deal_id_is_recorded_as_duplicate_deal(): void
    {
        $deal = app(DealImportService::class)->import($this->payload());
        $duplicatePayload = $this->payload();
        $duplicatePayload['deal_number'] = 'Lead #52837';

        $failure = app(DealImportService::class)->import($duplicatePayload);

        $this->assertInstanceOf(Deal::class, $deal);
        $this->assertInstanceOf(ImportFailure::class, $failure);
        $this->assertSame('DuplicateDeal', $failure->failed_check);
        $this->assertSame(1, Deal::count());
        $this->assertSame(1, $deal->items()->count());
        $this->assertSame(8, $deal->stages()->count());
    }

    public function test_a_late_bitrix_id_unique_constraint_violation_becomes_a_duplicate_deal_failure(): void
    {
        $injected = false;
        Deal::creating(function (Deal $deal) use (&$injected): void {
            if ($injected || $deal->bitrix_deal_id !== 'bitrix-52837') {
                return;
            }

            $injected = true;
            Deal::withoutEvents(function (): void {
                Deal::create([
                    'deal_number' => 'Deal #Existing',
                    'bitrix_deal_id' => 'bitrix-52837',
                    'bitrix_client_ref' => 'client-existing',
                    'status' => 'active',
                    'imported_at' => now(),
                ]);
            });
        });

        try {
            $failure = app(DealImportService::class)->import($this->payload());
        } finally {
            Event::forget('eloquent.creating: '.Deal::class);
        }

        $this->assertInstanceOf(ImportFailure::class, $failure);
        $this->assertSame('DuplicateDeal', $failure->failed_check);
        $this->assertSame(0, Deal::count());
        $this->assertDatabaseHas('stage_events', [
            'deal_id' => null,
            'stage' => 'lead_crm',
            'event_type' => 'check.failed',
        ]);
    }

    public function test_noncanonical_stage_aliases_are_ignored_by_the_import_service(): void
    {
        $payload = $this->payload();
        unset($payload['stage_name']);
        $payload['stage'] = 'Deal won';

        $failure = app(DealImportService::class)->import($payload);

        $this->assertInstanceOf(ImportFailure::class, $failure);
        $this->assertSame('DealStage', $failure->failed_check);
        $this->assertSame(0, Deal::count());
    }

    public function test_a_corrected_import_resolves_an_existing_open_failure_for_the_same_bitrix_id(): void
    {
        $invalidPayload = $this->payload();
        $invalidPayload['stage_name'] = 'In Progress';
        $failure = app(DealImportService::class)->import($invalidPayload);
        $correctedDeal = app(DealImportService::class)->import($this->payload());

        $this->assertInstanceOf(ImportFailure::class, $failure);
        $this->assertInstanceOf(Deal::class, $correctedDeal);
        $this->assertSame('resolved', $failure->fresh()->status);
        $this->assertSame(2, $failure->fresh()->attempts);
        $this->assertSame(1, Deal::count());
    }

    public function test_import_rejects_a_missing_bitrix_deal_id_before_writing_anything(): void
    {
        $payload = $this->payload();
        unset($payload['bitrix_deal_id']);

        try {
            app(DealImportService::class)->import($payload);
            $this->fail('A missing bitrix_deal_id must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                'bitrix_deal_id is required and must be a non-empty string.',
                $exception->getMessage(),
            );
        }

        $this->assertSame(0, Deal::count());
        $this->assertSame(0, ImportFailure::count());
        $this->assertSame(0, StageEvent::count());
    }

    public function test_import_rejects_a_blank_bitrix_deal_id_before_writing_anything(): void
    {
        $payload = $this->payload();
        $payload['bitrix_deal_id'] = " \t ";

        try {
            app(DealImportService::class)->import($payload);
            $this->fail('A blank bitrix_deal_id must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                'bitrix_deal_id is required and must be a non-empty string.',
                $exception->getMessage(),
            );
        }

        $this->assertSame(0, Deal::count());
        $this->assertSame(0, ImportFailure::count());
        $this->assertSame(0, StageEvent::count());
    }

    public function test_fractional_quantity_is_rejected_as_an_item_lines_failure(): void
    {
        $this->assertQuantityFailure(1.5);
    }

    public function test_zero_quantity_is_rejected_as_an_item_lines_failure(): void
    {
        $this->assertQuantityFailure(0);
    }

    public function test_nonnumeric_quantity_is_rejected_as_an_item_lines_failure(): void
    {
        $this->assertQuantityFailure('many');
    }

    public function test_import_failure_endpoints_require_authentication_and_retry_permission(): void
    {
        $this->getJson('/api/v1/order-tracking/import-failures')->assertUnauthorized();
        $failure = $this->failure();
        $retryUrl = "/api/v1/order-tracking/import-failures/{$failure->import_failure_id}/retry";
        $this->postJson($retryUrl)->assertUnauthorized();

        $employee = $this->actor('employee');
        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/order-tracking/import-failures')
            ->assertForbidden();
        $this->actingAs($employee, 'sanctum')
            ->postJson($retryUrl)
            ->assertForbidden();

        $this->actingAs($this->actor('dept_head'), 'sanctum')
            ->getJson('/api/v1/order-tracking/import-failures')
            ->assertOk();
    }

    public function test_retry_returns_503_without_changing_the_failure_when_bitrix_is_disconnected(): void
    {
        $failure = $this->failure();
        $admin = $this->actor('super_admin');
        $lastAttemptAt = $failure->last_attempt_at->toISOString();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/order-tracking/import-failures/{$failure->import_failure_id}/retry")
            ->assertStatus(503);

        $this->assertSame('needs_fixing', $failure->fresh()->status);
        $this->assertSame(1, $failure->fresh()->attempts);
        $this->assertSame($lastAttemptAt, $failure->fresh()->last_attempt_at->toISOString());
        $this->assertSame(0, Deal::count());
    }

    public function test_retry_does_not_fetch_source_again_after_the_failure_is_resolved(): void
    {
        $failure = $this->failure();
        $failure->update(['status' => 'resolved']);

        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->postJson("/api/v1/order-tracking/import-failures/{$failure->import_failure_id}/retry")
            ->assertOk();

        $this->assertSame('resolved', $failure->fresh()->status);
        $this->assertSame(1, $failure->fresh()->attempts);
    }

    public function test_retry_imports_using_the_current_payload_and_resolves_only_after_success(): void
    {
        $failure = $this->failure();
        $this->bindFakeSource($this->payload());

        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->postJson("/api/v1/order-tracking/import-failures/{$failure->import_failure_id}/retry")
            ->assertOk();

        $this->assertSame('resolved', $failure->fresh()->status);
        $this->assertSame(2, $failure->fresh()->attempts);
        $this->assertSame(1, Deal::count());
        $this->assertSame(8, Deal::firstOrFail()->stages()->count());
    }

    public function test_repeated_failed_retry_updates_the_open_failure_and_records_each_attempt(): void
    {
        $failure = $this->failure();
        $invalidPayload = $this->payload();
        $invalidPayload['stage_name'] = 'In Progress';
        $this->bindFakeSource($invalidPayload);

        $this->actingAs($this->actor('super_admin'), 'sanctum')
            ->postJson("/api/v1/order-tracking/import-failures/{$failure->import_failure_id}/retry")
            ->assertUnprocessable();

        $this->assertSame($failure->import_failure_id, $failure->fresh()->import_failure_id);
        $this->assertSame('needs_fixing', $failure->fresh()->status);
        $this->assertSame('DealStage', $failure->fresh()->failed_check);
        $this->assertSame(2, $failure->fresh()->attempts);
        $this->assertSame(1, ImportFailure::count());
        $this->assertSame(2, StageEvent::query()->where('event_type', 'check.failed')->count());
    }

    public function test_a_persistence_failure_rolls_back_the_deal_items_stages_and_import_event(): void
    {
        Event::listen('eloquent.creating: '.StageEvent::class, function (StageEvent $event): void {
            if ($event->event_type === 'deal.imported') {
                throw new \RuntimeException('Simulated history write failure.');
            }
        });

        try {
            app(DealImportService::class)->import($this->payload());
            $this->fail('The simulated history failure should be raised.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated history write failure.', $exception->getMessage());
        } finally {
            Event::forget('eloquent.creating: '.StageEvent::class);
        }

        $this->assertSame(0, Deal::count());
        $this->assertSame(0, DealStage::count());
        $this->assertSame(0, StageEvent::count());
    }

    private function actor(string $roleName): User
    {
        return User::factory()->create([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
        ]);
    }

    private function failure(): ImportFailure
    {
        $failure = ImportFailure::create([
            'bitrix_deal_id' => 'bitrix-52837',
            'deal_number' => 'Deal #52837',
            'failed_check' => 'DealStage',
            'reason' => 'The deal has not reached Deal won.',
            'status' => 'needs_fixing',
            'attempts' => 1,
            'last_attempt_at' => now(),
        ]);

        StageEvent::create([
            'deal_id' => null,
            'stage' => 'lead_crm',
            'event_type' => 'check.failed',
            'payload' => [
                'bitrix_deal_id' => $failure->bitrix_deal_id,
                'deal_number' => $failure->deal_number,
                'import_failure_id' => $failure->import_failure_id,
                'check_name' => $failure->failed_check,
                'reason' => $failure->reason,
            ],
        ]);

        return $failure;
    }

    private function payload(): array
    {
        return [
            'bitrix_deal_id' => 'bitrix-52837',
            'deal_number' => 'Deal #52837',
            'bitrix_client_ref' => 'client-100',
            'stage_name' => 'Deal won',
            'client_exists' => true,
            'items' => [
                ['product_name' => 'Router', 'quantity' => 2, 'unit_price' => 150.25],
            ],
        ];
    }

    private function assertQuantityFailure(mixed $quantity): void
    {
        $payload = $this->payload();
        $payload['items'][0]['quantity'] = $quantity;

        $failure = app(DealImportService::class)->import($payload);

        $this->assertInstanceOf(ImportFailure::class, $failure);
        $this->assertSame('ItemLines', $failure->failed_check);
        $this->assertSame(0, Deal::count());
    }

    private function bindFakeSource(array $payload): void
    {
        $this->app->instance(DealSource::class, new class($payload) implements DealSource
        {
            public function __construct(private readonly array $payload)
            {
            }

            public function fetchByBitrixDealId(string $bitrixDealId): array
            {
                return $this->payload;
            }
        });
    }
}
