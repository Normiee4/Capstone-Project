<?php

namespace App\Modules\ModuleRegistry\Services;

use App\Models\Module;
use App\Models\ModuleField;
use App\Models\ModuleRecord;

/** Keeps a module with creates_deals ready to supply Order Tracking. */
class DealModuleService
{
    private const FIELDS = [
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

    public function prepare(Module $module): void
    {
        $existing = $module->fields()->get()->keyBy(fn (ModuleField $field) => ModuleField::key($field->field_name));
        $order = (int) $existing->max('sort_order');

        foreach (self::FIELDS as $key => $type) {
            $field = $existing->get($key);
            if ($field === null) {
                $module->fields()->create([
                    'field_name' => $key,
                    'field_type' => $type,
                    'is_required' => $key === 'id',
                    'sort_order' => ++$order,
                ]);
            } elseif ($key === 'id') {
                $field->update(['is_required' => true]);
            } elseif ($key === 'items') {
                $field->update(['field_type' => 'items', 'enum_options' => null]);
            }
        }

        $module->unsetRelation('fields');
        $this->linkRecords($module);
    }

    /** Records saved before the switch was turned on have no deal id of their own yet. */
    private function linkRecords(Module $module): void
    {
        $used = $module->records()->whereNotNull('external_id')->pluck('external_id')->flip();

        $module->records()->whereNull('external_id')->eachById(function (ModuleRecord $record) use ($module, $used): void {
            $payload = $record->payload;
            foreach ($payload as $name => $value) {
                if (ModuleField::key((string) $name) === 'items' && is_string($value)) {
                    $payload[$name] = ItemList::parse($value) ?? $value;
                }
            }

            $id = $module->dealId($payload);
            if ($id !== null && (mb_strlen($id) > 50 || $used->has($id))) {
                $id = null;
            }
            if ($id !== null) {
                $used->put($id, true);
            }
            $record->update(['payload' => $payload, 'external_id' => $id]);
        }, 200, 'record_id');
    }
}
