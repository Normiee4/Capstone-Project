<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ModuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'module_id' => $this->module_id,
            'department_id' => $this->department_id,
            'department' => $this->whenLoaded('department', fn () => $this->department?->department_name),
            'name' => $this->name,
            'address_key' => $this->address_key,
            'aggregate_record' => $this->aggregate_record,
            'description' => $this->description,
            'type' => $this->type,
            'status' => $this->status,
            'connection_status' => $this->connection_status,
            'connection_config' => $this->maskedConnectionConfig(),
            'creates_deals' => (bool) $this->creates_deals,
            'fields' => $this->whenLoaded('fields', fn () => $this->fields->map(fn ($f) => [
                'field_id' => $f->field_id,
                'field_name' => $f->field_name,
                'field_type' => $f->field_type,
                'is_required' => $f->is_required,
                'enum_options' => $f->enum_options,
                'sort_order' => $f->sort_order,
            ])->values()),
            'pipeline_rules' => $this->whenLoaded('pipelineRules', fn () => $this->pipelineRules->map(fn ($r) => [
                'rule_id' => $r->rule_id,
                'field_name' => $r->field_name,
                'rule_type' => $r->rule_type,
                'rule_value' => $r->rule_value,
                'error_message' => $r->error_message,
                'is_active' => $r->is_active,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
