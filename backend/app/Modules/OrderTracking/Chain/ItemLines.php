<?php

namespace App\Modules\OrderTracking\Chain;

class ItemLines implements Handler
{
    public function handle(array $payload): ?CheckFailure
    {
        $items = $payload['items'] ?? null;

        if (!is_array($items) || count($items) === 0) {
            return new CheckFailure(
                'ItemLines',
                'Item quantity and price must be above zero.',
            );
        }

        foreach ($items as $item) {
            if (!is_array($item)) {
                return new CheckFailure(
                    'ItemLines',
                    'Item quantity and price must be above zero.',
                );
            }

            $quantity = $item['quantity'] ?? null;
            $price = $item['unit_price']
                ?? $item['selling_price']
                ?? $item['price']
                ?? null;

            if (!is_numeric($quantity) || (float) $quantity <= 0
                || !is_numeric($price) || (float) $price <= 0) {
                return new CheckFailure(
                    'ItemLines',
                    'Item quantity and price must be above zero.',
                );
            }
        }

        return null;
        
    }
}
