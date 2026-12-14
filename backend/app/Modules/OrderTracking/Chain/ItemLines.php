<?php

namespace App\Modules\OrderTracking\Chain;

class ItemLines implements Handler
{
    public const PRODUCT_NAME_REASON = 'Each item must have a valid product name, quantity, and unit price.';

    public function handle(array $payload): ?CheckFailure
    {
        $items = $payload['items'] ?? null;

        if (!is_array($items) || count($items) === 0) {
            return new CheckFailure(
                'ItemLines',
                'Item quantity and price must be above zero.',
            );
        }

        $completeDealTotal = 0.0;

        foreach ($items as $item) {
            if (!is_array($item)) {
                return new CheckFailure(
                    'ItemLines',
                    'Item quantity and price must be above zero.',
                );
            }

            $quantity = $item['quantity'] ?? null;
            $price = $item['unit_price'] ?? null;

            if (!is_numeric($quantity) || (float) $quantity <= 0
                || !is_numeric($price) || (float) $price < 0) {
                return new CheckFailure(
                    'ItemLines',
                    'Item quantity and price must be above zero.',
                );
            }

            $completeDealTotal += (float) $quantity * (float) $price;
        }

        if ($completeDealTotal <= 0) {
            return new CheckFailure(
                'ItemLines',
                'Item quantity and price must be above zero.',
            );
        }

        foreach ($items as $item) {
            if (!is_string($item['product_name'] ?? null) || trim($item['product_name']) === '') {
                return new CheckFailure('ItemLines', self::PRODUCT_NAME_REASON);
            }
        }

        return null;
    }
}
