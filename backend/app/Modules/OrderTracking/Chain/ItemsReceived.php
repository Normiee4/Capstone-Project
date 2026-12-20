<?php

namespace App\Modules\OrderTracking\Chain;

class ItemsReceived implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        // not_required: a service-only deal has nothing to receive.
        if (! in_array($payload['inventory_status'] ?? null, ['done', 'not_required'], true)) {
            return new CheckFailure('ItemsReceived', 'The items have not been received yet.');
        }

        return null;
    }
}
