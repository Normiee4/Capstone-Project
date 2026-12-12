<?php

namespace App\Modules\OrderTracking\Chain;

class DuplicatePo implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        $items = $payload['items'] ?? [];
        $seen = [];

        foreach ($items as $item) {
            $dealItemId = (int) ($item['deal_item_id'] ?? 0);
            if ($dealItemId > 0) {
                if (isset($seen[$dealItemId])) {
                    return new CheckFailure('DuplicatePo', 'A deal item cannot be repeated within a purchase order.');
                }
                $seen[$dealItemId] = true;
            }
        }

        foreach (array_map('intval', $payload['generated_deal_item_ids'] ?? []) as $dealItemId) {
            if (isset($seen[$dealItemId])) {
                return new CheckFailure('DuplicatePo', 'A deal item is already present on a generated purchase order.');
            }
        }

        return null;
    }
}
