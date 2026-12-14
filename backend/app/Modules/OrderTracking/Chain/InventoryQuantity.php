<?php

namespace App\Modules\OrderTracking\Chain;

class InventoryQuantity implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        $items = $payload['items'] ?? [];
        $seen = [];

        foreach ($items as $item) {
            $poItemId = (int) ($item['po_item_id'] ?? 0);
            $quantity = $item['quantity'] ?? null;

            if (isset($seen[$poItemId])) {
                return new CheckFailure('Quantity', 'A purchase order item cannot be received more than once in a request.');
            }
            $seen[$poItemId] = true;

            if (!is_int($quantity) && !(is_string($quantity) && ctype_digit($quantity))) {
                return new CheckFailure('Quantity', 'Each received quantity must be a positive integer.');
            }
            $quantity = (int) $quantity;
            if ($quantity <= 0) {
                return new CheckFailure('Quantity', 'Each received quantity must be a positive integer.');
            }

            $openQuantity = (int) ($payload['open_quantities'][$poItemId] ?? 0);
            if ($quantity > $openQuantity) {
                return new CheckFailure('Quantity', 'The received quantity cannot exceed the open quantity.');
            }
        }

        return null;
    }
}
