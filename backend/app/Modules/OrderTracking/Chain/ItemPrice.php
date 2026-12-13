<?php

namespace App\Modules\OrderTracking\Chain;

class ItemPrice implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        foreach (($payload['items'] ?? []) as $item) {
            $unitCost = $item['unit_cost'] ?? null;

            if (!is_numeric($unitCost) || (float) $unitCost <= 0) {
                return new CheckFailure('ItemPrice', 'Every purchase order item must have a unit cost greater than zero.');
            }
        }

        return null;
    }
}
