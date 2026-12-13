<?php

namespace App\Modules\OrderTracking\Chain;

class SourceType implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        $sourceType = $payload['source_type'] ?? null;

        if (!is_string($sourceType) || !in_array($sourceType, ['customer_order', 'reserved'], true)) {
            return new CheckFailure('SourceType', 'The purchase order source type is not supported.');
        }

        return null;
    }
}
