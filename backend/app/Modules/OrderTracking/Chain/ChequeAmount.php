<?php

namespace App\Modules\OrderTracking\Chain;

class ChequeAmount implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        // All amounts are in cents.
        if ($payload['amount_cents'] > $payload['po_total_cents'] - $payload['paid_cents']) {
            return new CheckFailure('ChequeAmount', 'The cheque is more than what is left to pay on this purchase order.');
        }

        return null;
    }
}
