<?php

namespace App\Modules\OrderTracking\Chain;

class DealDetails implements Handler
{
    private const ITEM_KEYS = ['product_name', 'quantity', 'unit_price'];

    public function handle(array $payload): ?CheckFailure
    {
        $clientReference = $payload['bitrix_client_ref'] ?? null;
        $items = $payload['items'] ?? null;

        if (! is_string($clientReference) || trim($clientReference) === '') {
            return new CheckFailure(
                'DealDetails',
                'A client reference is required.',
            );
        }

        if (! is_array($items) || $items === [] || ! array_is_list($items)) {
            return new CheckFailure(
                'DealDetails',
                'At least one complete deal item is required.',
            );
        }

        $hasPricedItem = false;

        foreach ($items as $item) {
            if (! is_array($item)
                || count($item) !== count(self::ITEM_KEYS)
                || array_diff(array_keys($item), self::ITEM_KEYS) !== []
                || array_diff(self::ITEM_KEYS, array_keys($item)) !== []) {
                return new CheckFailure(
                    'DealDetails',
                    'Each item must contain only a product name, quantity, and unit price.',
                );
            }

            if (! is_string($item['product_name']) || trim($item['product_name']) === ''
                || ! is_int($item['quantity']) || $item['quantity'] <= 0
                || ! $this->isMoney($item['unit_price'])) {
                return new CheckFailure(
                    'DealDetails',
                    'Each item must have a product name, positive integer quantity, and a unit price of zero or more.',
                );
            }

            $hasPricedItem = $hasPricedItem || (float) $item['unit_price'] > 0;
        }

        // Free items are fine, as on import, as long as the deal is worth something.
        if (! $hasPricedItem) {
            return new CheckFailure(
                'DealDetails',
                'At least one item must have a unit price above zero.',
            );
        }

        return null;
    }

    private function isMoney(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', $value) === 1;
    }
}
