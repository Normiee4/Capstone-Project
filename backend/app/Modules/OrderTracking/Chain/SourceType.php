<?php

namespace App\Modules\OrderTracking\Chain;

class SourceType implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        $sourceType = $payload['source_type'] ?? null;

        if ($sourceType !== 'customer_order') {
            return new CheckFailure('SourceType', 'The purchase order source type is not supported.');
        }

        return null;
    }
}
