<?php

namespace App\Modules\OrderTracking\Chain;

use App\Models\OrderTracking\VatType as VatTypeModel;

class VatType implements Handler
{
    private const ALLOWED_TYPES = ['inclusive', 'zero-rated', 'exempt'];

    public function handle(array $payload): ?CheckFailure
    {
        $vatTypeId = $payload['vat_type_id'] ?? null;

        if (!is_int($vatTypeId) || $vatTypeId <= 0) {
            return new CheckFailure(
                'VatType',
                'A valid VAT type must be selected.',
            );
        }

        $vatType = VatTypeModel::query()->find($vatTypeId);

        if ($vatType === null || !in_array($vatType->name, self::ALLOWED_TYPES, true)) {
            return new CheckFailure(
                'VatType',
                'The selected VAT type is not supported.',
            );
        }

        return null;
    }
}
