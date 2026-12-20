<?php

namespace App\Modules\OrderTracking\Chain;

class NoActiveReport implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        if ($payload['has_other_active_report'] ?? false) {
            return new CheckFailure(
                'NoActiveReport',
                'This purchase order already has a saved receiving report. Post that one first.',
            );
        }

        return null;
    }
}
