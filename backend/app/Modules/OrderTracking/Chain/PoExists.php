<?php

namespace App\Modules\OrderTracking\Chain;

class PoExists implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        $po = $payload['po'] ?? null;
        if ($po === null || $po->status === 'draft') {
            return new CheckFailure('PoExists', 'The purchase order does not exist or is not active.');
        }

        return null;
    }
}
