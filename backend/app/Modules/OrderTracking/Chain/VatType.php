<?php

namespace App\Modules\OrderTracking\Chain;

class VatType implements Handler
{
    public function handle(array $payload): ?CheckFailure
    {
        $vatTypeId = $payload['vat_type_id'] ?? null;

        if (!is_int($vatTypeId) || $vatTypeId <= 0) {
            return new CheckFailure(
                'VatType',
                'A valid VAT type must be selected.',
            );
        }

        if (VatTypeResolver::resolve($vatTypeId) === null) {
            return new CheckFailure(
                'VatType',
                'The selected VAT type is not supported.',
            );
        }

        return null;
    }
}
