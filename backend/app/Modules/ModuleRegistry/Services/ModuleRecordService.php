<?php

namespace App\Modules\ModuleRegistry\Services;

use App\Models\Module;
use App\Models\ModuleRecord;
use App\Models\User;
use App\Modules\IAM\Services\AuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ModuleRecordService
{
    public function __construct(
        private PipelineValidationService $pipeline,
        private AuditService $audit,
    ) {}

    /**
     * Clean, validate and bulk-import records into a module.
     *
     * With $skipInvalid the good rows are saved and the bad ones returned.
     * Otherwise one bad row stops the import.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{imported_count: int, records: list<ModuleRecord>, valid_rows: list<array<string, mixed>>, rejected_count: int, duplicate_count: int, errors: list<array<string, mixed>>}
     */
    public function import(Module $module, array $rows, string $source = 'import', ?int $assignedTo = null, bool $skipInvalid = false): array
    {
        $validation = $this->pipeline->validateBatch($module, $rows);

        if ($validation['invalid_count'] > 0 && (! $skipInvalid || $validation['valid_count'] === 0)) {
            throw ValidationException::withMessages([
                'records' => ['One or more rows failed schema or pipeline validation.'],
                'row_errors' => array_map(
                    static fn (array $error) => "Row {$error['row']}: ".implode(' ', $error['errors']),
                    $validation['errors'],
                ),
            ]);
        }

        $rows = $validation['valid_rows'];

        $firstField = $module->fields()->first()?->field_name;
        $known = $module->creates_deals && $source !== 'api'
            ? $module->records()->whereIn('external_id', array_filter(array_map(
                fn (array $row) => $module->dealId($this->payloadOf($row)),
                $rows,
            )))->get()->keyBy('external_id')
            : collect();
        $created = DB::transaction(function () use ($module, $rows, $source, $assignedTo, $firstField, $known): array {
            $inserted = [];

            foreach ($rows as $row) {
                $payload = $this->payloadOf($row);
                // Only the sync may name the external id. Other rows take it from their deal id field.
                $externalId = $source === 'api' ? ($row['external_id'] ?? null) : $module->dealId($payload);
                $record = $known->get($externalId ?? '');
                if ($record !== null) {
                    $payload = array_replace($record->payload, $payload);
                    $record->update(['payload' => $payload, 'aggregate_key' => $this->dealTitle($module, $payload)]);
                    $inserted[] = $record;

                    continue;
                }

                $aggregateKey = $row['aggregate_key']
                    ?? $this->dealTitle($module, $payload)
                    ?? ($firstField !== null && isset($payload[$firstField]) ? (string) $payload[$firstField] : null);
                $workflowStatus = isset($row['status']) && in_array($row['status'], ['open', 'in_progress', 'completed', 'approved', 'archived'], true)
                    ? $row['status']
                    : 'open';

                $inserted[] = ModuleRecord::create([
                    'module_id' => $module->module_id,
                    'department_id' => $module->department_id,
                    'assigned_to' => $row['assigned_to'] ?? $assignedTo,
                    'aggregate_key' => $aggregateKey,
                    'external_id' => $externalId,
                    'status' => $workflowStatus,
                    'payload' => $payload,
                    'source' => $source,
                ]);
            }

            return $inserted;
        });

        $this->audit->log('records.imported', $module, [
            'count' => count($created),
            'rejected' => $validation['invalid_count'],
            'duplicates' => $validation['duplicate_count'],
            'source' => $source,
        ]);

        return [
            'imported_count' => count($created),
            'records' => $created,
            'valid_rows' => $rows,
            'rejected_count' => $validation['invalid_count'],
            'duplicate_count' => $validation['duplicate_count'],
            'errors' => $validation['errors'],
        ];
    }

    /**
     * Keep the original file under imports/{module}, with the cleaned and rejected
     * rows in subfolders under the same name. All go to the default disk.
     *
     * @param  array{valid_rows: list<array<string, mixed>>, errors: list<array<string, mixed>>}  $result
     */
    public function keepFiles(Module $module, UploadedFile $file, array $result): void
    {
        $directory = "imports/{$module->module_id}";
        $original = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'import';
        $name = now()->format('Ymd-His').'_'.Str::lower(Str::random(6)).'_'.Str::limit($original, 80, '').'.csv';

        $rejected = array_map(
            static fn (array $error) => $error['data'] + ['rejected_because' => implode(' ', $error['errors'])],
            $result['errors'],
        );

        $stored = $file->storeAs($directory, $name) !== false
            && $this->storeCsv("{$directory}/cleaned/{$name}", $result['valid_rows'])
            && ($rejected === [] || $this->storeCsv("{$directory}/rejected/{$name}", $rejected));

        // The records are already saved, so a storage failure must not fail the import.
        if (! $stored) {
            Log::warning('Import files could not be stored.', ['module_id' => $module->module_id]);
        }
    }

    /** @param  list<array<string, mixed>>  $rows  rows from one CSV, so they share the same columns */
    private function storeCsv(string $path, array $rows): bool
    {
        $handle = fopen('php://temp', 'w+b');

        if ($rows !== []) {
            fputcsv($handle, array_keys($rows[0]), escape: '');
        }

        foreach ($rows as $row) {
            fputcsv($handle, array_map(
                static fn (mixed $value) => is_array($value) ? ItemList::text($value) : $value,
                $row,
            ), escape: '');
        }

        rewind($handle);
        $stored = Storage::put($path, $handle);

        if (is_resource($handle)) {
            fclose($handle);
        }

        return $stored !== false;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Module $module, array $data, User $actor): ModuleRecord
    {
        $payload = $data['payload'] ?? [];
        $errors = $this->pipeline->validateRow($module->loadMissing(['fields', 'pipelineRules']), $payload);

        if ($errors !== []) {
            throw ValidationException::withMessages(['payload' => $errors]);
        }

        $record = ModuleRecord::create([
            'module_id' => $module->module_id,
            'department_id' => $module->department_id,
            'assigned_to' => $data['assigned_to'] ?? $actor->id,
            'aggregate_key' => $data['aggregate_key'] ?? $this->dealTitle($module, $payload),
            'external_id' => $this->newDealId($module, $payload),
            'status' => $data['status'] ?? 'open',
            'payload' => $payload,
            'source' => $data['source'] ?? 'manual',
        ]);

        $this->audit->log('record.created', $record);

        return $record;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Module $module, ModuleRecord $record, array $data): ModuleRecord
    {
        if (array_key_exists('payload', $data)) {
            $errors = $this->pipeline->validateRow($module->loadMissing(['fields', 'pipelineRules']), $data['payload']);
            if ($errors !== []) {
                throw ValidationException::withMessages(['payload' => $errors]);
            }
            if ($module->creates_deals && $record->external_id === null) {
                $record->external_id = $this->newDealId($module, $data['payload']);
            } elseif ($module->creates_deals && $module->dealId($data['payload']) !== $record->external_id) {
                throw ValidationException::withMessages(['payload' => ['The deal id of a record cannot change.']]);
            }
        }

        $record->update(array_filter([
            'aggregate_key' => $data['aggregate_key'] ?? null,
            'status' => $data['status'] ?? null,
            'payload' => $data['payload'] ?? null,
            'assigned_to' => $data['assigned_to'] ?? null,
        ], static fn ($v) => $v !== null));

        $this->audit->log('record.updated', $record);

        return $record->fresh();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function payloadOf(array $row): array
    {
        return isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : $row;
    }

    /** @param  array<string, mixed>  $payload */
    private function dealTitle(Module $module, array $payload): ?string
    {
        $title = $module->creates_deals ? Module::valueOf($payload, 'title') : null;

        return is_scalar($title) ? mb_substr((string) $title, 0, 150) : null;
    }

    /** @param  array<string, mixed>  $payload */
    private function newDealId(Module $module, array $payload): ?string
    {
        $dealId = $module->dealId($payload);

        if ($dealId !== null && $module->records()->where('external_id', $dealId)->exists()) {
            throw ValidationException::withMessages([
                'payload' => ["Deal id {$dealId} already has a record in this module."],
            ]);
        }

        return $dealId;
    }

    public function archive(ModuleRecord $record): ModuleRecord
    {
        $record->update(['status' => 'archived']);
        $this->audit->log('record.archived', $record);

        return $record->fresh();
    }
}
