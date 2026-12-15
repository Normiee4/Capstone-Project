<?php

namespace App\Modules\OrderTracking\Chain;

class NotInvoiced implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        if (($payload['has_invoice'] ?? false) === true) {
            return new CheckFailure('NotInvoiced', 'The deal already has a sales invoice.');
        }

        return null;
    }
}
