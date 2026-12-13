<?php

namespace App\Modules\OrderTracking\Chain;

class PoOpen implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        $po = $payload['po'] ?? null;
        if ($po !== null && !in_array($po->status, ['generated', 'partially_received'], true)) {
            return new CheckFailure('PoOpen', 'The purchase order is not open for receiving.');
        }

        return null;
    }
}
