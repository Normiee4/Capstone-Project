<?php

namespace App\Modules\ModuleRegistry\Services;

use App\Models\Module;
use App\Models\ModuleRecord;
use App\Models\User;
use App\Modules\IAM\Services\AuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModuleRegistryService
{
    public function __construct(
        private PipelineValidationService $pipeline,
        private ModuleRecordService $recordService,
        private DealModuleService $dealModules,
        private AuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function register(array $data, User $actor, ?UploadedFile $importFile = null): Module
    {
        $module = DB::transaction(function () use ($data, $actor): Module {
            $type = $data['type'] ?? 'native';

            $module = Module::create([
                'department_id' => $data['department_id'],
                'name' => $data['name'],
                'address_key' => $data['address_key'],
                'aggregate_record' => $data['aggregate_record'],
                'description' => $data['description'] ?? null,
                'type' => $type,
                'status' => $data['status'] ?? 'active',
                'connection_status' => $type === 'external'
                    ? ($data['connection_status'] ?? 'pending')
                    : 'n/a',
                'connection_config' => $type === 'external' ? $this->connectionConfig($data['connection_config'] ?? null) : null,
                'creates_deals' => $data['creates_deals'] ?? false,
                'created_by' => $actor->id,
            ]);

            $this->syncFields($module, $data['fields'] ?? []);
            if ($module->creates_deals) {
                $this->dealModules->prepare($module);
            }

            return $module;
        });

        $rows = $importFile !== null
            ? $this->pipeline->parseCsv($importFile)
            : ($data['records'] ?? []);

        if ($rows !== []) {
            $result = $this->recordService->import($module, $rows, 'import');

            if ($importFile !== null) {
                $this->recordService->keepFiles($module, $importFile, $result);
            }
        }

        $this->audit->log('module.created', $module);

        return $module->load(['department', 'fields', 'pipelineRules']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Module $module, array $data): Module
    {
        DB::transaction(function () use ($module, $data): void {
            $type = $data['type'] ?? $module->type;

            $module->update([
                'department_id' => $data['department_id'] ?? $module->department_id,
                'name' => $data['name'] ?? $module->name,
                'address_key' => $data['address_key'] ?? $module->address_key,
                'aggregate_record' => $data['aggregate_record'] ?? $module->aggregate_record,
                'description' => $data['description'] ?? $module->description,
                'type' => $type,
                'connection_status' => $type === 'external'
                    ? ($data['connection_status'] ?? $module->connection_status)
                    : 'n/a',
                'connection_config' => $type === 'external'
                    ? ($this->connectionConfig($data['connection_config'] ?? null, $module) ?? $module->connection_config)
                    : null,
                'creates_deals' => $data['creates_deals'] ?? $module->creates_deals,
            ]);

            if (array_key_exists('fields', $data)) {
                $module->fields()->delete();
                $this->syncFields($module, $data['fields'] ?? []);
            }
            if ($module->creates_deals) {
                $this->dealModules->prepare($module);
            }
        });

        $this->audit->log('module.updated', $module);

        return $module->fresh(['department', 'fields', 'pipelineRules']);
    }

    public function setStatus(Module $module, string $status): Module
    {
        $module->update(['status' => $status]);
        $this->audit->log('module.status_changed', $module, ['status' => $status]);

        return $module->fresh(['department', 'fields', 'pipelineRules']);
    }

    public function delete(Module $module): void
    {
        $module->delete();
        $this->audit->log('module.deleted', $module);
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     */
    public function syncPipelineRules(Module $module, array $rules): Module
    {
        DB::transaction(function () use ($module, $rules): void {
            $module->pipelineRules()->delete();

            foreach ($rules as $rule) {
                $module->pipelineRules()->create([
                    'field_name' => $rule['field_name'],
                    'rule_type' => $rule['rule_type'],
                    'rule_value' => $rule['rule_value'] ?? null,
                    'error_message' => $rule['error_message'] ?? null,
                    'is_active' => $rule['is_active'] ?? true,
                ]);
            }
        });

        $this->audit->log('pipeline.rules_updated', $module, ['count' => count($rules)]);

        return $module->fresh(['department', 'fields', 'pipelineRules']);
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(User $actor): array
    {
        $roleName = $actor->role?->role_name;

        if ($roleName === 'super_admin') {
            return [
                'role' => 'super_admin',
                'modules' => [
                    'total' => Module::count(),
                    'active' => Module::where('status', 'active')->count(),
                    'inactive' => Module::where('status', 'inactive')->count(),
                    'native' => Module::where('type', 'native')->count(),
                    'external' => Module::where('type', 'external')->count(),
                ],
                'integration_hub' => [
                    'connected' => Module::where('type', 'external')->where('connection_status', 'connected')->count(),
                    'disconnected' => Module::where('type', 'external')->where('connection_status', 'disconnected')->count(),
                    'pending' => Module::where('type', 'external')->where('connection_status', 'pending')->count(),
                ],
            ];
        }

        if ($roleName === 'dept_head') {
            $deptId = $actor->department_id;
            $recordsQuery = ModuleRecord::where('department_id', $deptId);
            $totalRecords = (clone $recordsQuery)->count();
            $completedRecords = (clone $recordsQuery)->whereIn('status', ['completed', 'approved'])->count();

            return [
                'role' => 'dept_head',
                'department_modules' => Module::where('department_id', $deptId)->count(),
                'active_modules' => Module::where('department_id', $deptId)->where('status', 'active')->count(),
                'kpis' => [
                    'total_records' => $totalRecords,
                    'completed_records' => $completedRecords,
                    'completion_rate' => $totalRecords > 0 ? round(($completedRecords / $totalRecords) * 100, 1) : 0.0,
                ],
            ];
        }

        $myRecords = ModuleRecord::where('assigned_to', $actor->id);
        $total = (clone $myRecords)->count();
        $open = (clone $myRecords)->whereIn('status', ['open', 'in_progress'])->count();
        $completed = (clone $myRecords)->whereIn('status', ['completed', 'approved'])->count();

        return [
            'role' => 'employee',
            'department_modules' => Module::where('department_id', $actor->department_id)->where('status', 'active')->count(),
            'tasks' => [
                'total' => $total,
                'open' => $open,
                'completed' => $completed,
            ],
            'bandwidth' => [
                'active_load' => $open,
            ],
            'performance' => [
                'completion_rate' => $total > 0 ? round(($completed / $total) * 100, 1) : 0.0,
            ],
        ];
    }

    /**
     * The edit form sends hidden URLs back as it received them, so those keep their saved value.
     *
     * @param  array<string, mixed>|null  $config
     * @return array<string, mixed>|null
     */
    private function connectionConfig(?array $config, ?Module $module = null): ?array
    {
        $masked = $module?->maskedConnectionConfig() ?? [];

        foreach ($config ?? [] as $key => $value) {
            if (! is_string($value) || ! str_contains($value, Module::HIDDEN)) {
                continue;
            }

            if ($value !== ($masked[$key] ?? null)) {
                throw ValidationException::withMessages([
                    "connection_config.{$key}" => ['Enter the full URL. Part of it is still hidden.'],
                ]);
            }

            $config[$key] = $module->connection_config[$key];
        }

        return $config;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    private function syncFields(Module $module, array $fields): void
    {
        foreach (array_values($fields) as $index => $field) {
            $module->fields()->create([
                'field_name' => $field['field_name'],
                'field_type' => $field['field_type'],
                'is_required' => $field['is_required'] ?? false,
                'enum_options' => $field['field_type'] === 'status' ? ($field['enum_options'] ?? []) : null,
                'sort_order' => $field['sort_order'] ?? $index,
            ]);
        }
    }
}
