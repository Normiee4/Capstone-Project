<?php

namespace App\Modules\OrderTracking\Chain;

class ItemOnPo implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        $poItemIds = array_map(
            'intval',
            $payload['po_item_ids'] ?? [],
        );

        foreach (($payload['items'] ?? []) as $item) {
            if (!in_array((int) ($item['po_item_id'] ?? 0), $poItemIds, true)) {
                return new CheckFailure('ItemOnPo', 'A received item does not belong to the purchase order.');
            }
        }

        return null;
    }
}
