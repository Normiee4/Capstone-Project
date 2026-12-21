<?php

namespace App\Modules\OrderTracking\Chain;

class Certificate2307 implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        if ((float) $payload['withholding_amount'] <= 0) {
            return new CheckFailure('Certificate2307', 'The invoice has no withholding, so no 2307 is needed.');
        }

        if ($payload['received_on'] !== null) {
            return new CheckFailure('Certificate2307', 'The 2307 is already recorded.');
        }

        return null;
    }
}
