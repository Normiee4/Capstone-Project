<?php

namespace App\Modules\OrderTracking\Chain;

class DealApproved implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        $review = $payload['review'] ?? null;
        $approvedAt = is_array($review) ? ($review['approved_at'] ?? null) : null;

        if ($approvedAt === null) {
            return new CheckFailure('DealApproved', 'The deal has not been approved.');
        }

        return null;
    }
}
