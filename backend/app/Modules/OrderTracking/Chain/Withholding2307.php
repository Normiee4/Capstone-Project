<?php

namespace App\Modules\OrderTracking\Chain;

class Withholding2307 implements Handler
{
    public function handle(array $payload): ?CheckFailure
    {
        if (!AccountingTotalsCalculator::profileIsValid($payload)) {
            return $this->failure();
        }

        $vatType = VatTypeResolver::resolve($payload['vat_type_id'] ?? null);

        if ($vatType === null || AccountingTotalsCalculator::calculate($payload, $vatType) === null) {
            return $this->failure();
        }

        return null;
    }

    private function failure(): CheckFailure
    {
        return new CheckFailure(
            'Withholding2307',
            'A supported VAT and withholding profile must be selected.',
        );
    }
}
