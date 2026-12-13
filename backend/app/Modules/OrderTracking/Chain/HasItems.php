<?php

namespace App\Modules\OrderTracking\Chain;

class HasItems implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        $items = $payload['items'] ?? [];

        if (!is_array($items) || count($items) === 0) {
            return new CheckFailure('HasItems', 'At least one purchase order item is required.');
        }

        return null;
    }
}
