<?php

namespace App\Modules\OrderTracking\Chain;

class UnpaidBalance implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        if (!array_key_exists('unpaid_balance_result', $payload)
            || !is_bool($payload['unpaid_balance_result'])) {
            return new CheckFailure(
                'UnpaidBalance',
                'The unpaid balance result must be a boolean.',
            );
        }

        if ($payload['unpaid_balance_result']) {
            return new CheckWarning(
                'UnpaidBalance',
                'The client has previous unpaid deals.',
            );
        }

        return null;
    }
}
