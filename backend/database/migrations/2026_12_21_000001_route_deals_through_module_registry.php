<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BITRIX24_WEBHOOK = '~^https://[^/]+/rest/\d+/[^/]+/?$~';

    private const FIELD_TYPES = ['int', 'amount', 'text', 'date', 'status'];

    /** The fields a deal needs, as they were when this migration was written. */
    private const DEAL_FIELDS = [
        'id' => 'text',
        'title' => 'text',
        'stage' => 'text',
        'client_id' => 'text',
        'items' => 'items',
        'client_name' => 'text',
        'client_contact' => 'text',
        'client_phone' => 'text',
        'client_email' => 'text',
        'client_address' => 'text',
        'sales_agent' => 'text',
    ];

    public function up(): void
    {
        Schema::table('modules', function (Blueprint $table) {
            $table->boolean('creates_deals')->default(false);
            $table->text('connection_config')->nullable()->change();
        });
        Schema::table('module_fields', function (Blueprint $table) {
            $table->enum('field_type', [...self::FIELD_TYPES, 'items'])->change();
        });
        Schema::table('module_records', function (Blueprint $table) {
            $table->string('external_id', 50)->nullable();
            // external_id comes first, so the foreign key keeps its own module_id index.
            $table->unique(['external_id', 'module_id'], 'module_records_external_module_unique');
        });
        Schema::create('module_sync_runs', function (Blueprint $table) {
            $table->id('sync_run_id');
            $table->foreignId('module_id')->constrained('modules', 'module_id')->cascadeOnDelete();
            $table->enum('status', ['success', 'partial', 'failed']);
            $table->unsignedInteger('found_count')->default(0);
            $table->unsignedInteger('added_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('rejected_count')->default(0);
            $table->string('message', 255)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
        });
        Schema::table('deals', function (Blueprint $table) {
            $table->string('client_name', 255)->nullable();
            $table->string('client_contact', 255)->nullable();
            $table->string('client_phone', 255)->nullable();
            $table->string('client_email', 255)->nullable();
            $table->string('client_address', 500)->nullable();
            $table->string('sales_agent', 255)->nullable();
        });

        $this->moveBitrix24Modules();

        foreach (DB::table('modules')->whereNotNull('connection_config')->get(['module_id', 'connection_config']) as $module) {
            DB::table('modules')->where('module_id', $module->module_id)
                ->update(['connection_config' => Crypt::encryptString($module->connection_config)]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('modules')->whereNotNull('connection_config')->get(['module_id', 'connection_config']) as $module) {
            DB::table('modules')->where('module_id', $module->module_id)
                ->update(['connection_config' => Crypt::decryptString($module->connection_config)]);
        }

        $this->itemListsBackToText();

        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn(['client_name', 'client_contact', 'client_phone', 'client_email', 'client_address', 'sales_agent']);
        });
        Schema::dropIfExists('module_sync_runs');
        Schema::table('module_records', function (Blueprint $table) {
            $table->dropUnique('module_records_external_module_unique');
        });
        Schema::table('module_records', function (Blueprint $table) {
            $table->dropColumn('external_id');
        });
        Schema::table('module_fields', function (Blueprint $table) {
            $table->enum('field_type', self::FIELD_TYPES)->change();
        });
        Schema::table('modules', function (Blueprint $table) {
            $table->json('connection_config')->nullable()->change();
        });
        Schema::table('modules', function (Blueprint $table) {
            $table->dropColumn('creates_deals');
        });
    }

    /**
     * Deals reached these modules from Order Tracking before. The first connected one now supplies
     * them, so imports continue without a setup step.
     */
    private function moveBitrix24Modules(): void
    {
        $modules = DB::table('modules')->where('type', 'external')->orderBy('module_id')->get()
            ->filter(fn (object $module) => preg_match(
                self::BITRIX24_WEBHOOK,
                trim((string) (json_decode((string) $module->connection_config, true)['endpoint'] ?? '')),
            ) === 1);
        $source = $modules->first(fn (object $module) => $module->status === 'active' && $module->connection_status === 'connected')
            ?? $modules->first();

        foreach ($modules as $module) {
            $names = $module === $source ? $this->addDealFields($module->module_id) : [];
            $this->linkRecords($module->module_id, $names);
        }
    }

    /** @return array<string, string> the module's own field names by deal field */
    private function addDealFields(int $moduleId): array
    {
        DB::table('modules')->where('module_id', $moduleId)->update(['creates_deals' => true]);

        $names = [];
        foreach (DB::table('module_fields')->where('module_id', $moduleId)->pluck('field_name') as $name) {
            $names[$this->key($name)] ??= $name;
        }

        $order = (int) DB::table('module_fields')->where('module_id', $moduleId)->max('sort_order');
        foreach (self::DEAL_FIELDS as $key => $type) {
            if (isset($names[$key])) {
                continue;
            }
            DB::table('module_fields')->insert([
                'module_id' => $moduleId,
                'field_name' => $key,
                'field_type' => $type,
                'is_required' => $key === 'id',
                'sort_order' => ++$order,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $names[$key] = $key;
        }
        DB::table('module_fields')->where('module_id', $moduleId)->where('field_name', $names['id'])
            ->update(['is_required' => true]);
        DB::table('module_fields')->where('module_id', $moduleId)->where('field_name', $names['items'])
            ->update(['field_type' => 'items', 'enum_options' => null]);

        return $names;
    }

    /** @param  array<string, string>  $names */
    private function linkRecords(int $moduleId, array $names): void
    {
        $records = DB::table('module_records')
            ->join('deals', 'deals.deal_number', '=', 'module_records.aggregate_key')
            ->where('module_records.module_id', $moduleId)
            ->where('module_records.source', 'api')
            ->whereNotNull('deals.bitrix_deal_id')
            ->orderBy('module_records.record_id')
            ->get(['module_records.record_id', 'module_records.payload', 'deals.deal_id', 'deals.bitrix_deal_id', 'deals.bitrix_client_ref'])
            ->unique('bitrix_deal_id');

        foreach ($records as $record) {
            $payload = json_decode($record->payload, true) ?? [];
            if ($names !== []) {
                $payload[$names['id']] = $record->bitrix_deal_id;
                $payload[$names['stage']] = 'Deal won';
                $payload[$names['client_id']] = $record->bitrix_client_ref;
                // The deal still has the exact lines, so the saved text does not have to be split.
                $payload[$names['items']] = DB::table('deal_items')->where('deal_id', $record->deal_id)->orderBy('deal_item_id')->get()
                    ->map(fn (object $item) => [
                        'product_name' => $item->product_name,
                        'quantity' => (int) $item->quantity,
                        'unit_price' => number_format((float) $item->unit_price, 2, '.', ''),
                    ])->all();
            }

            DB::table('module_records')->where('record_id', $record->record_id)->update([
                'external_id' => $record->bitrix_deal_id,
                'payload' => json_encode($payload),
            ]);
        }
    }

    private function itemListsBackToText(): void
    {
        foreach (DB::table('module_fields')->where('field_type', 'items')->get() as $field) {
            $records = DB::table('module_records')->where('module_id', $field->module_id)->get(['record_id', 'payload']);
            foreach ($records as $record) {
                $payload = json_decode($record->payload, true) ?? [];
                if (! is_array($payload[$field->field_name] ?? null)) {
                    continue;
                }
                $payload[$field->field_name] = implode('; ', array_map(
                    static fn (array $item) => "{$item['quantity']} x {$item['product_name']} @ {$item['unit_price']}",
                    $payload[$field->field_name],
                ));
                DB::table('module_records')->where('record_id', $record->record_id)->update(['payload' => json_encode($payload)]);
            }
            DB::table('module_fields')->where('field_id', $field->field_id)->update(['field_type' => 'text']);
        }
    }

    private function key(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_');
    }
};
