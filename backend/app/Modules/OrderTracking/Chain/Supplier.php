<?php

namespace App\Modules\OrderTracking\Chain;

class Supplier implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        if (($payload['source_type'] ?? null) !== 'customer_order') {
            return null;
        }

        $supplierName = $payload['supplier_name'] ?? null;
        if (!is_string($supplierName) || trim($supplierName) === '') {
            return new CheckFailure('Supplier', 'A supplier name is required for customer orders.');
        }

        return null;
    }
}
