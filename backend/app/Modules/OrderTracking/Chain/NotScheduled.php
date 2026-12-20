<?php

namespace App\Modules\OrderTracking\Chain;

class NotScheduled implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        if (($payload['has_delivery'] ?? false) === true) {
            return new CheckFailure('NotScheduled', 'The deal already has a delivery.');
        }

        return null;
    }
}
