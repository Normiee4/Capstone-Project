<?php

namespace App\Modules\OrderTracking\Chain;

class DealDetails implements Handler
{
    private const ITEM_KEYS = ['product_name', 'quantity', 'unit_price'];

    public function handle(array $payload): ?CheckFailure
    {
        $clientReference = $payload['bitrix_client_ref'] ?? null;
        $items = $payload['items'] ?? null;

        if (!is_string($clientReference) || trim($clientReference) === '') {
            return new CheckFailure(
                'DealDetails',
                'A client reference is required.',
            );
        }

        if (!is_array($items) || $items === [] || !array_is_list($items)) {
            return new CheckFailure(
                'DealDetails',
                'At least one complete deal item is required.',
            );
        }

        foreach ($items as $item) {
            if (!is_array($item)
                || count($item) !== count(self::ITEM_KEYS)
                || array_diff(array_keys($item), self::ITEM_KEYS) !== []
                || array_diff(self::ITEM_KEYS, array_keys($item)) !== []) {
                return new CheckFailure(
                    'DealDetails',
                    'Each item must contain only a product name, quantity, and unit price.',
                );
            }

            if (!is_string($item['product_name']) || trim($item['product_name']) === ''
                || !is_int($item['quantity']) || $item['quantity'] <= 0
                || !$this->isPositiveDecimal($item['unit_price'])) {
                return new CheckFailure(
                    'DealDetails',
                    'Each item must have a product name, positive integer quantity, and positive unit price.',
                );
            }
        }

        return null;
    }

    private function isPositiveDecimal(mixed $value): bool
    {
        if (!is_string($value)
            || preg_match('/^\d{1,13}(?:\.\d{1,2})?$/D', $value) !== 1) {
            return false;
        }

        return (float) $value > 0;
    }
}
