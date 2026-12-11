<?php

namespace App\Modules\OrderTracking\Chain;

use App\Models\OrderTracking\VatType as VatTypeModel;

final class VatTypeResolver
{
    private const ALLOWED_TYPES = ['inclusive', 'zero-rated', 'exempt'];

    public static function resolve(mixed $vatTypeId): ?string
    {
        if (!is_int($vatTypeId) || $vatTypeId <= 0) {
            return null;
        }

        $vatType = VatTypeModel::query()->find($vatTypeId);

        if ($vatType === null || !in_array($vatType->name, self::ALLOWED_TYPES, true)) {
            return null;
        }

        return $vatType->name;
    }
}
