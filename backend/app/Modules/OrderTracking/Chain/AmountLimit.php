<?php

namespace App\Modules\OrderTracking\Chain;

class AmountLimit implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        // Amounts are compared in cents to avoid float rounding.
        if ((int) round((float) $payload['amount'] * 100) > (int) round((float) $payload['unpaid_amount'] * 100)) {
            return new CheckFailure('AmountLimit', 'The amount is more than the unpaid amount.');
        }

        return null;
    }
}
