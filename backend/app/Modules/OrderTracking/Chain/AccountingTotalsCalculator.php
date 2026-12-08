<?php

namespace App\Modules\OrderTracking\Chain;

final class AccountingTotalsCalculator
{
    private const MAX_MONEY_CENTS = 999_999_999_999_999;

    /**
     * @return array{
     *     gross_cents: int,
     *     vat_cents: int,
     *     net_cents: int,
     *     withholding_2307_cents: int,
     *     withholding_cents: int|null,
     *     amount_due_cents: int|null,
     *     government_combination_supported: bool
     * }|null
     */
    public static function calculate(array $payload, string $vatType): ?array
    {
        $saleCategory = $payload['sale_category'] ?? null;
        $isGovernment = $payload['is_government'] ?? null;

        if (!in_array($saleCategory, ['products', 'services'], true) || !is_bool($isGovernment)) {
            return null;
        }

        $grossCents = self::grossCentsFromItems($payload['items'] ?? null);

        if ($grossCents === null) {
            return null;
        }

        if ($vatType === 'inclusive') {
            $vatCents = self::roundRatioHalfUp($grossCents, 3, 28);
        } elseif ($vatType === 'zero-rated') {
            $vatCents = 0;
        } else {
            return null;
        }

        $netCents = $grossCents - $vatCents;
        $governmentCombinationSupported = ! $isGovernment
            || ($vatType === 'inclusive' && $saleCategory === 'products');

        if ($vatType === 'inclusive') {
            $rate = $saleCategory === 'products' ? 1 : 2;
            $withholding2307Cents = self::roundRatioHalfUp($netCents, $rate, 100);
        } else {
            $withholding2307Cents = self::roundRatioHalfUp($grossCents, 1, 100);
        }

        if ($isGovernment && $vatType === 'inclusive' && $saleCategory === 'products') {
            $withholdingCents = self::roundRatioHalfUp($netCents, 6, 100);
        } elseif ($governmentCombinationSupported) {
            $withholdingCents = $withholding2307Cents;
        } else {
            $withholdingCents = null;
        }

        return [
            'gross_cents' => $grossCents,
            'vat_cents' => $vatCents,
            'net_cents' => $netCents,
            'withholding_2307_cents' => $withholding2307Cents,
            'withholding_cents' => $withholdingCents,
            'amount_due_cents' => $withholdingCents === null
                ? null
                : $grossCents - $withholdingCents,
            'government_combination_supported' => $governmentCombinationSupported,
        ];
    }

    public static function profileIsValid(array $payload): bool
    {
        return in_array($payload['sale_category'] ?? null, ['products', 'services'], true)
            && is_bool($payload['is_government'] ?? null);
    }

    public static function moneyToCents(mixed $value, bool $allowZero = true): ?int
    {
        if (!is_string($value) || preg_match('/^\d+(?:\.\d{1,2})?$/D', $value) !== 1) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $whole = ltrim($whole, '0');
        $whole = $whole === '' ? '0' : $whole;

        if (strlen($whole) > 13) {
            return null;
        }

        $cents = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');

        if ($cents > self::MAX_MONEY_CENTS || (! $allowZero && $cents === 0)) {
            return null;
        }

        return $cents;
    }

    private static function grossCentsFromItems(mixed $items): ?int
    {
        if (!is_array($items) || $items === [] || !array_is_list($items)) {
            return null;
        }

        $grossCents = 0;

        foreach ($items as $item) {
            if (!is_array($item)
                || !is_string($item['product_name'] ?? null)
                || trim($item['product_name']) === ''
                || !is_int($item['quantity'] ?? null)
                || $item['quantity'] <= 0) {
                return null;
            }

            $unitPriceCents = self::moneyToCents($item['unit_price'] ?? null, false);

            if ($unitPriceCents === null) {
                return null;
            }

            $remainingCents = self::MAX_MONEY_CENTS - $grossCents;

            if ($unitPriceCents > intdiv($remainingCents, $item['quantity'])) {
                return null;
            }

            $grossCents += $unitPriceCents * $item['quantity'];
        }

        return $grossCents;
    }

    private static function roundRatioHalfUp(int $amountCents, int $numerator, int $denominator): int
    {
        return intdiv($amountCents * $numerator + intdiv($denominator, 2), $denominator);
    }
}
