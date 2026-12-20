<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ModuleRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'record_id' => $this->record_id,
            'module_id' => $this->module_id,
            'department_id' => $this->department_id,
            'assigned_to' => $this->assigned_to,
            'aggregate_key' => $this->aggregate_key,
            'external_id' => $this->external_id,
            'status' => $this->status,
            'payload' => $this->payload,
            'source' => $this->source,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
