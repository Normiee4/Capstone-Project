<?php

namespace App\Modules\OrderTracking\Chain;

class PoChequeable implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        if (! in_array($payload['status'], ['generated', 'partially_received', 'received'], true)) {
            return new CheckFailure('PoChequeable', 'Only a generated or received purchase order can be paid by cheque.');
        }

        return null;
    }
}
