<?php

namespace App\Modules\ModuleRegistry\Services;

use App\Models\Module;
use App\Models\ModuleRecord;
use App\Models\OrderTracking\Deal;
use Illuminate\Support\Facades\Log;
use Throwable;

class ModuleSyncService
{
    public function __construct(
        private ModuleRecordService $records,
        private PipelineValidationService $pipeline,
        private Bitrix24DealDetails $details,
    ) {}

    /**
     * Copy Order Tracking's Bitrix24 deals into every connected module that uses the same webhook.
     *
     * @return int number of records added
     */
    public function sync(bool $onlyDue = false): int
    {
        $webhookUrl = rtrim(trim((string) config('services.bitrix24.webhook_url')), '/');
        if ($webhookUrl === '') {
            return 0;
        }

        $added = 0;
        $modules = Module::query()
            ->with(['fields', 'pipelineRules'])
            ->where('type', 'external')
            ->where('status', 'active')
            ->where('connection_status', 'connected')
            ->get();

        foreach ($modules as $module) {
            // shortcut: Bitrix24 is the only supported source, add a reader here when a second system is connected.
            if (! str_starts_with(trim((string) ($module->connection_config['endpoint'] ?? '')).'/', $webhookUrl.'/')
                || ($onlyDue && ! $this->isDue($module))) {
                continue;
            }

            try {
                $added += $this->syncDeals($module);
            } catch (Throwable $exception) {
                // One broken module must not stop the others.
                Log::warning('Module sync failed.', [
                    'module_id' => $module->module_id,
                    'exception' => $exception::class,
                ]);
            }
        }

        return $added;
    }

    private function isDue(Module $module): bool
    {
        $interval = strtolower(trim((string) ($module->connection_config['sync_interval'] ?? '')));
        $minutes = preg_match('/^([1-9]\d{0,3})\s*(m|h)/', $interval, $match)
            ? (int) $match[1] * ($match[2] === 'h' ? 60 : 1)
            : 15;

        return intdiv(now()->getTimestamp(), 60) % $minutes === 0;
    }

    private function syncDeals(Module $module): int
    {
        $existing = $module->records()->where('source', 'api')->get()->keyBy('aggregate_key');

        // Archived records are left alone, and an archived deal does not come back.
        $deals = Deal::query()
            ->whereNotNull('bitrix_deal_id')
            ->with('items')
            ->orderBy('deal_id')
            ->get()
            ->reject(fn (Deal $deal) => $existing->get($deal->deal_number)?->status === 'archived');

        // shortcut: re-reads every deal each time, limit it to recently changed deals when there are thousands.
        $details = $this->details->fetch($deals->pluck('bitrix_deal_id')->all());
        $newRows = [];
        $rejected = 0;

        foreach ($deals as $deal) {
            $payload = $this->payload($module, $deal, $details[$deal->bitrix_deal_id] ?? []);
            $record = $existing->get($deal->deal_number);

            if ($record === null) {
                $newRows[] = ['aggregate_key' => $deal->deal_number, 'payload' => $payload];
            } elseif (! $this->refresh($module, $record, $payload)) {
                $rejected++;
            }
        }

        $result = $newRows === [] ? null : $this->records->import($module, $newRows, 'api', skipInvalid: true);
        $rejected += $result['rejected_count'] ?? 0;

        if ($rejected > 0) {
            Log::warning('Module sync skipped deals that do not fit the module fields.', [
                'module_id' => $module->module_id,
                'rejected' => $rejected,
            ]);
        }

        return $result['imported_count'] ?? 0;
    }

    /** Supplier details are often added after a deal is won, so saved records follow Bitrix24. */
    private function refresh(Module $module, ModuleRecord $record, array $payload): bool
    {
        $validation = $this->pipeline->validateBatch($module, [array_replace($record->payload, $payload)]);
        if ($validation['invalid_count'] > 0) {
            return false;
        }

        $fresh = $validation['valid_rows'][0];
        foreach ($fresh as $name => $value) {
            // Compared as JSON because a saved 2300.0 comes back as 2300.
            if (json_encode($value) !== json_encode($record->payload[$name] ?? null)) {
                $this->records->update($module, $record, ['payload' => $fresh]);
                break;
            }
        }

        return true;
    }

    /**
     * The deal's values under the module's own field names. Fields Bitrix24 does not have are left out.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function payload(Module $module, Deal $deal, array $details): array
    {
        $values = [
            'id' => $deal->bitrix_deal_id,
            'title' => $deal->deal_number,
            'price' => round($deal->items->sum(fn ($item) => $item->quantity * (float) $item->unit_price), 2),
            'quantity' => $deal->items->sum('quantity'),
            'items' => $deal->items
                ->map(fn ($item) => "{$item->quantity} x {$item->product_name} @ {$item->unit_price}")
                ->implode('; '),
        ] + $details;

        $payload = [];
        foreach ($module->fields as $field) {
            $name = Bitrix24DealDetails::fieldName($field->field_name);
            if (array_key_exists($name, $values)) {
                $payload[$field->field_name] = $values[$name];
            }
        }

        return $payload;
    }
}
