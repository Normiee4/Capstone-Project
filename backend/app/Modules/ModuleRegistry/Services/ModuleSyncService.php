<?php

namespace App\Modules\ModuleRegistry\Services;

use App\Models\Module;
use App\Models\ModuleField;
use App\Models\ModuleRecord;
use App\Models\ModuleSyncRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ModuleSyncService
{
    public function __construct(
        private ModuleRecordService $records,
        private PipelineValidationService $pipeline,
        private Bitrix24DealDetails $details,
    ) {}

    /**
     * Copy won Bitrix24 deals into every connected module that has a Bitrix24 webhook.
     *
     * @return int number of records added
     */
    public function sync(bool $onlyDue = false): int
    {
        $added = 0;
        $modules = Module::query()
            ->with(['fields', 'pipelineRules'])
            ->where('type', 'external')
            ->where('status', 'active')
            ->where('connection_status', 'connected')
            ->get();

        foreach ($modules as $module) {
            // shortcut: Bitrix24 is the only supported source, add a reader here when a second system is connected.
            if (! Bitrix24Client::isWebhook($module->connection_config['endpoint'] ?? null)
                || ($onlyDue && ! $this->isDue($module))) {
                continue;
            }

            $added += $this->syncModule($module)->added_count;
        }

        return $added;
    }

    /** Read one record again from Bitrix24. Records from other sources are left as they are. */
    public function refreshRecord(ModuleRecord $record): void
    {
        $module = $record->module->loadMissing(['fields', 'pipelineRules']);
        $endpoint = $module->connection_config['endpoint'] ?? null;

        if ($record->source !== 'api' || $record->external_id === null) {
            return;
        }
        if ($module->connection_status !== 'connected' || ! Bitrix24Client::isWebhook($endpoint)) {
            throw new RuntimeException('Bitrix24 is not connected.');
        }

        $bitrix = new Bitrix24Client($endpoint);
        $details = $this->details->fetch($bitrix, [$record->external_id])[$record->external_id] ?? null;
        if ($details === null) {
            throw new RuntimeException('Bitrix24 no longer has this deal.');
        }

        $this->refresh($module, $record, $this->payload($module, $record->external_id, $details, $bitrix->productRows($record->external_id)));
    }

    private function isDue(Module $module): bool
    {
        $interval = strtolower(trim((string) ($module->connection_config['sync_interval'] ?? '')));
        $minutes = preg_match('/^([1-9]\d{0,3})\s*(m|h)/', $interval, $match)
            ? (int) $match[1] * ($match[2] === 'h' ? 60 : 1)
            : 15;

        return intdiv(now()->getTimestamp(), 60) % $minutes === 0;
    }

    private function syncModule(Module $module): ModuleSyncRun
    {
        $run = new ModuleSyncRun([
            'module_id' => $module->module_id,
            'found_count' => 0,
            'added_count' => 0,
            'updated_count' => 0,
            'rejected_count' => 0,
            'started_at' => now(),
        ]);

        try {
            $this->syncDeals($module, $run);
            $run->status = $run->rejected_count > 0 ? 'partial' : 'success';
            if ($run->rejected_count > 0) {
                $run->message = "{$run->rejected_count} deal(s) do not fit the module fields or rules.";
            }
        } catch (Throwable $exception) {
            // One broken module must not stop the others. Only our own messages are safe to keep.
            $run->status = 'failed';
            $run->message = $exception::class === RuntimeException::class
                ? Str::limit($exception->getMessage(), 250)
                : 'The sync stopped because of an unexpected error.';
        }

        $run->finished_at = now();
        $run->save();

        if ($run->status !== 'success') {
            Log::warning('Module sync was not complete.', [
                'module_id' => $module->module_id,
                'sync_run_id' => $run->sync_run_id,
                'reason' => $run->message,
            ]);
        }

        $module->syncRuns()
            ->where('started_at', '<', now()->subDays(30))
            ->where('sync_run_id', '!=', $this->lastSuccess($module)?->sync_run_id ?? 0)
            ->delete();

        return $run;
    }

    private function syncDeals(Module $module, ModuleSyncRun $run): void
    {
        $bitrix = new Bitrix24Client($module->connection_config['endpoint']);
        $wonIds = $bitrix->wonDealIds($this->startPoint($module));

        $records = $module->records()->whereNotNull('external_id')->get()->keyBy('external_id');
        $newIds = array_values(array_filter($wonIds, static fn (string $id) => ! $records->has($id)));
        $run->found_count = count($newIds);

        // Archived records are left alone, and an archived deal does not come back.
        $synced = $records->filter(fn (ModuleRecord $record) => $record->source === 'api' && $record->status !== 'archived');

        // shortcut: re-reads every deal each time, limit it to recently changed deals when there are thousands.
        $details = $this->details->fetch($bitrix, [...$synced->keys()->map(strval(...))->all(), ...$newIds]);

        $this->addRecords($module, $bitrix, array_intersect_key($details, array_flip($newIds)), $run);
        $this->refreshRecords($module, $bitrix, $synced, $details, $run);
    }

    private function startPoint(Module $module): CarbonImmutable
    {
        $configured = trim((string) config('services.bitrix24.import_from'));

        try {
            $importFrom = $configured === '' ? null : CarbonImmutable::parse($configured);
        } catch (Throwable) {
            $importFrom = null;
        }
        if ($importFrom === null) {
            throw new RuntimeException('BITRIX24_IMPORT_FROM is missing or is not a date.');
        }

        $last = $this->lastSuccess($module)?->started_at;

        // The overlap catches a deal that Bitrix24 lists a little late.
        return $last === null
            ? $importFrom
            : $last->toImmutable()->subMinutes(max(0, (int) config('services.bitrix24.overlap_minutes', 5)))->max($importFrom);
    }

    private function lastSuccess(Module $module): ?ModuleSyncRun
    {
        return $module->syncRuns()->where('status', 'success')->latest('sync_run_id')->first();
    }

    /** @param  array<string, array<string, mixed>>  $details  by Bitrix24 deal id */
    private function addRecords(Module $module, Bitrix24Client $bitrix, array $details, ModuleSyncRun $run): void
    {
        $rows = [];
        foreach ($details as $id => $values) {
            $rows[] = [
                'external_id' => (string) $id,
                'aggregate_key' => mb_substr($values['title'], 0, 150),
                'payload' => $this->payload($module, (string) $id, $values, $bitrix->productRows((string) $id)),
            ];
        }
        if ($rows === []) {
            return;
        }

        try {
            $result = $this->records->import($module, $rows, 'api', skipInvalid: true);
            $run->added_count = $result['imported_count'];
            $run->rejected_count += $result['rejected_count'];
        } catch (ValidationException) {
            // Raised when no row at all is valid.
            $run->rejected_count += count($rows);
        }
    }

    /**
     * @param  Collection<string, ModuleRecord>  $records
     * @param  array<string, array<string, mixed>>  $details
     */
    private function refreshRecords(Module $module, Bitrix24Client $bitrix, Collection $records, array $details, ModuleSyncRun $run): void
    {
        foreach ($records as $id => $record) {
            $values = $details[$id] ?? null;
            if ($values === null) {
                continue;
            }

            // Item lines need one request per deal, so they are only read for deals that changed.
            $changed = filled($values['modified_at'] ?? null)
                && CarbonImmutable::parse($values['modified_at'])->gt($record->updated_at);
            $rows = $changed ? $bitrix->productRows((string) $id) : null;

            $updated = $this->refresh($module, $record, $this->payload($module, (string) $id, $values, $rows));
            if ($updated === null) {
                $run->rejected_count++;

                continue;
            }
            $run->updated_count += (int) $updated;
            if ($changed) {
                $record->touch();
            }
        }
    }

    /**
     * Supplier details are often added after a deal is won, so saved records follow Bitrix24.
     *
     * @param  array<string, mixed>  $payload
     * @return bool|null whether something changed, or null when the module rejects the new values
     */
    private function refresh(Module $module, ModuleRecord $record, array $payload): ?bool
    {
        $validation = $this->pipeline->validateBatch($module, [array_replace($record->payload, $payload)]);
        if ($validation['invalid_count'] > 0) {
            return null;
        }

        $fresh = $validation['valid_rows'][0];
        foreach ($fresh as $name => $value) {
            $saved = $record->payload[$name] ?? null;
            // MySQL reorders the keys of saved lists, and a saved 2300.0 comes back as 2300.
            $same = is_array($value) ? $value == $saved : json_encode($value) === json_encode($saved);
            if (! $same) {
                $title = Module::valueOf($fresh, 'title');
                $this->records->update($module, $record, [
                    'payload' => $fresh,
                    'aggregate_key' => is_string($title) ? mb_substr($title, 0, 150) : null,
                ]);

                return true;
            }
        }

        return false;
    }

    /**
     * The deal's values under the module's own field names. Fields Bitrix24 does not have are left out.
     *
     * @param  array<string, mixed>  $details
     * @param  list<array<string, mixed>>|null  $items  null keeps the saved item lines
     * @return array<string, mixed>
     */
    private function payload(Module $module, string $dealId, array $details, ?array $items): array
    {
        $values = ['id' => $dealId, 'stage' => 'Deal won'] + $details;
        if ($items !== null) {
            $values = [
                'items' => $items,
                'price' => round(array_sum(array_map(static fn (array $item) => $item['quantity'] * (float) $item['unit_price'], $items)), 2),
                'quantity' => array_sum(array_column($items, 'quantity')),
            ] + $values;
        } else {
            unset($values['items'], $values['price'], $values['quantity']);
        }

        $payload = [];
        foreach ($module->fields as $field) {
            $name = ModuleField::key($field->field_name);
            if (array_key_exists($name, $values)) {
                $value = $values[$name];
                $payload[$field->field_name] = is_array($value) && $field->field_type !== 'items' ? ItemList::text($value) : $value;
            }
        }

        return $payload;
    }
}
