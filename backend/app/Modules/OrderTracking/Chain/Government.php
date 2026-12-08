<?php

namespace App\Modules\OrderTracking\Chain;

class Government implements Handler
{
    public function handle(array $payload): ?CheckFailure
    {
        if (!AccountingTotalsCalculator::profileIsValid($payload)) {
            return $this->failure();
        }

        $vatType = VatTypeResolver::resolve($payload['vat_type_id'] ?? null);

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

    private function failure(): CheckFailure
    {
        return new CheckFailure(
            'Government',
            'The government withholding profile is not supported.',
        );
    }
}
