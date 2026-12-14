<?php

namespace App\Modules\OrderTracking\Chain;

class ItemsReceived implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        if (($payload['inventory_status'] ?? null) !== 'done') {
            return new CheckFailure('ItemsReceived', 'The items have not been received yet.');
        }

        return null;
    }
}
