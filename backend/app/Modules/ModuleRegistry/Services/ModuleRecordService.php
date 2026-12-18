<?php

namespace App\Modules\ModuleRegistry\Services;

use App\Models\Module;
use App\Models\ModuleRecord;
use App\Models\User;
use App\Modules\IAM\Services\AuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ModuleRecordService
{
    public function __construct(
        private PipelineValidationService $pipeline,
        private AuditService $audit,
    ) {}

    /**
     * Validate and bulk-import records into a module.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{imported_count: int, records: list<ModuleRecord>}
     */
    public function import(Module $module, array $rows, string $source = 'import', ?int $assignedTo = null): array
    {
        $validation = $this->pipeline->validateBatch($module, $rows);

        if ($validation['invalid_count'] > 0) {
            throw ValidationException::withMessages([
                'records' => ['One or more rows failed schema or pipeline validation.'],
                'row_errors' => $validation['errors'],
            ]);
        }

        $firstField = $module->fields()->first()?->field_name;
        $created = DB::transaction(function () use ($module, $rows, $source, $assignedTo, $firstField): array {
            $inserted = [];

            foreach ($rows as $row) {
                $payload = isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : $row;
                $aggregateKey = $row['aggregate_key']
                    ?? ($firstField !== null && isset($payload[$firstField]) ? (string) $payload[$firstField] : null);
                $workflowStatus = isset($row['status']) && in_array($row['status'], ['open', 'in_progress', 'completed', 'approved', 'archived'], true)
                    ? $row['status']
                    : 'open';

                $inserted[] = ModuleRecord::create([
                    'module_id' => $module->module_id,
                    'department_id' => $module->department_id,
                    'assigned_to' => $row['assigned_to'] ?? $assignedTo,
                    'aggregate_key' => $aggregateKey,
                    'status' => $workflowStatus,
                    'payload' => $payload,
                    'source' => $source,
                ]);
            }

            return $inserted;
        });

        $this->audit->log('records.imported', $module, [
            'count' => count($created),
            'source' => $source,
        ]);

        return [
            'imported_count' => count($created),
            'records' => $created,
        ];
    }

    /** Keep the original import file on the default disk, under imports/{module}. */
    public function keepUpload(Module $module, UploadedFile $file): void
    {
        $name = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'import';
        $path = $file->storeAs(
            "imports/{$module->module_id}",
            now()->format('Ymd-His').'_'.Str::lower(Str::random(6)).'_'.Str::limit($name, 80, '').'.csv',
        );

        // The records are already saved, so a storage failure must not fail the import.
        if ($path === false) {
            Log::warning('Import file could not be stored.', ['module_id' => $module->module_id]);
        }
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
            'aggregate_key' => $data['aggregate_key'] ?? null,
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

    public function archive(ModuleRecord $record): ModuleRecord
    {
        $record->update(['status' => 'archived']);
        $this->audit->log('record.archived', $record);

        return $record->fresh();
    }
}
