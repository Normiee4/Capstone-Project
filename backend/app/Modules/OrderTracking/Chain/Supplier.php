<?php

namespace App\Modules\OrderTracking\Chain;

class Supplier implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        if (($payload['supplier_id'] ?? null) === null) {
            return new CheckFailure('Supplier', 'A purchase order needs one supplier.');
        }

        return null;
    }
}
