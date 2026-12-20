<?php

namespace App\Modules\ModuleRegistry\Services;

/** The value of an "items" field: a list of product_name, quantity and unit_price. */
class ItemList
{
    private const LINE = '/^(?<quantity>\d+(?:\.\d+)?)\s*x\s+(?<name>.+?)\s+@\s*(?:₱|PHP|P)?\s*(?<price>\d{1,3}(?:,\d{3})+(?:\.\d{1,2})?|\d+(?:\.\d{1,2})?)$/iu';

    /**
     * Reads "2 x Router @ 150.25; 1 x Cable @ 10". Returns null unless every part fits,
     * so a product name that contains ";" is rejected instead of cut.
     *
     * @return list<array{product_name: string, quantity: int|float, unit_price: string}>|null
     */
    public static function parse(string $text): ?array
    {
        $items = [];

        foreach (preg_split('/[;\r\n]+/', $text, flags: PREG_SPLIT_NO_EMPTY) as $part) {
            if (trim($part) === '') {
                continue;
            }
            if (preg_match(self::LINE, trim($part), $match) !== 1) {
                return null;
            }
            $items[] = [
                'product_name' => $match['name'],
                'quantity' => $match['quantity'] + 0,
                'unit_price' => number_format((float) str_replace(',', '', $match['price']), 2, '.', ''),
            ];
        }

        return $items === [] ? null : $items;
    }

    /** @param  list<array<string, mixed>>  $items */
    public static function text(array $items): string
    {
        return implode('; ', array_map(
            static fn (array $item) => "{$item['quantity']} x {$item['product_name']} @ {$item['unit_price']}",
            $items,
        ));
    }

    /** Business checks, such as a quantity above zero, belong to the module that uses the list. */
    public static function isValid(mixed $items): bool
    {
        if (! is_array($items) || ! array_is_list($items)) {
            return false;
        }

        foreach ($items as $item) {
            $name = $item['product_name'] ?? null;
            $quantity = $item['quantity'] ?? null;
            if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 255
                || ! is_numeric($quantity) || abs((float) $quantity) > 4294967295
                || ! is_scalar($item['unit_price'] ?? null)
                || preg_match('/^-?\d{1,13}(\.\d{1,2})?$/', (string) $item['unit_price']) !== 1) {
                return false;
            }
        }

        return true;
    }
}
