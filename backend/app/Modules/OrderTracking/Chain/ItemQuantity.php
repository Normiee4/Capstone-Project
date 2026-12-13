<?php

namespace App\Modules\OrderTracking\Chain;

class ItemQuantity implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        $dealItems = $payload['deal_items'] ?? [];
        $items = $payload['items'] ?? [];

        if (!is_array($dealItems) || !is_array($items)) {
            return new CheckFailure('ItemQuantity', 'The purchase order item quantities are invalid.');
        }

        $quantities = [];
        foreach ($dealItems as $dealItem) {
            $quantities[(int) $dealItem['deal_item_id']] = (int) $dealItem['quantity'];
        }

        foreach ($items as $item) {
            $dealItemId = (int) ($item['deal_item_id'] ?? 0);
            $quantity = (int) ($item['quantity'] ?? -1);

            if (!array_key_exists($dealItemId, $quantities)
                || $quantity !== $quantities[$dealItemId]) {
                return new CheckFailure(
                    'ItemQuantity',
                    'Each requested quantity must match the deal item and the item must belong to this deal.',
                );
            }
        }

        return null;
    }
}
