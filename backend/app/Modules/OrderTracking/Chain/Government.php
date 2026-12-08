<?php

namespace App\Modules\OrderTracking\Chain;

use App\Models\OrderTracking\VatType as VatTypeModel;

class Government implements Handler
{
    public function handle(array $payload): ?CheckFailure
    {
        if (!AccountingTotalsCalculator::profileIsValid($payload)) {
            return $this->failure();
        }

        $vatType = $this->requestedVatType($payload);

        if ($vatType === null) {
            return $this->failure();
        }

        $calculation = AccountingTotalsCalculator::calculate($payload, $vatType);

        if (($payload['is_government'] ?? null) === true
            && ($calculation === null || ! $calculation['government_combination_supported'])) {
            return $this->failure();
        }

        return null;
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
            'Government',
            'The government withholding profile is not supported.',
        );
    }
}
