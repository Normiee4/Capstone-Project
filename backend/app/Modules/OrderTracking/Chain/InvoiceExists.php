<?php

namespace App\Modules\OrderTracking\Chain;

class InvoiceExists implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        if (($payload['has_invoice'] ?? false) !== true) {
            return new CheckFailure('InvoiceExists', 'The deal has no issued invoice.');
        }

        return null;
    }
}
