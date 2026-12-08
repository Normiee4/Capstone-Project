<?php

namespace App\Modules\OrderTracking\Chain;

use App\Models\OrderTracking\VatType as VatTypeModel;

class TotalComputation implements Handler
{
    private const AMOUNT_KEYS = ['subtotal', 'vat_amount', 'withholding_amount', 'total'];

    public function handle(array $payload): ?CheckFailure
    {
        $suppliedAmounts = $this->suppliedAmounts($payload);

        if ($suppliedAmounts === null || !AccountingTotalsCalculator::profileIsValid($payload)) {
            return $this->failure();
        }

        $vatType = $this->requestedVatType($payload);

        if ($vatType === null) {
            return $this->failure();
        }

        $calculation = AccountingTotalsCalculator::calculate($payload, $vatType);

        if ($calculation === null
            || ! $calculation['government_combination_supported']
            || !is_int($calculation['withholding_cents'])
            || !is_int($calculation['amount_due_cents'])) {
            return $this->failure();
        }

        $recomputedAmounts = [
            'subtotal' => $calculation['gross_cents'],
            'vat_amount' => $calculation['vat_cents'],
            'withholding_amount' => $calculation['withholding_cents'],
            'total' => $calculation['amount_due_cents'],
        ];

        foreach (self::AMOUNT_KEYS as $key) {
            if ($suppliedAmounts[$key] !== $recomputedAmounts[$key]) {
                return $this->failure();
            }
        }

        return null;
    }

    /**
     * @return array<string, int>|null
     */
    private function suppliedAmounts(array $payload): ?array
    {
        $amounts = [];

        foreach (self::AMOUNT_KEYS as $key) {
            $amount = AccountingTotalsCalculator::moneyToCents($payload[$key] ?? null);

            if ($amount === null) {
                return null;
            }

            $amounts[$key] = $amount;
        }

        return $amounts;
    }

    private function requestedVatType(array $payload): ?string
    {
        $vatTypeId = $payload['vat_type_id'] ?? null;

        if (!is_int($vatTypeId) || $vatTypeId <= 0) {
            return null;
        }

        $vatType = VatTypeModel::query()->find($vatTypeId);

        if ($vatType === null || !in_array($vatType->name, ['inclusive', 'zero-rated', 'exempt'], true)) {
            return null;
        }

        return $vatType->name;
    }

    private function failure(): CheckFailure
    {
        return new CheckFailure(
            'TotalComputation',
            'The supplied totals do not match the recomputed amounts.',
        );
    }
}
