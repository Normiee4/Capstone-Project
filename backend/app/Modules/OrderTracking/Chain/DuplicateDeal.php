<?php

namespace App\Modules\OrderTracking\Chain;

use App\Models\OrderTracking\Deal;
use App\Modules\OrderTracking\Services\TextSanitizer;

class DuplicateDeal implements Handler
{
    public function handle(array $payload): ?CheckFailure
    {
        $dealNumber = $payload['deal_number'] ?? null;

        if (!is_string($dealNumber)) {
            return null;
        }

        $sanitizedDealNumber = TextSanitizer::sanitize($dealNumber);
        if ($sanitizedDealNumber === '') {
            return null;
        }

        $existingDeals = Deal::query()
            ->whereNotNull('deal_number')
            ->pluck('deal_number');

        foreach ($existingDeals as $existingDealNumber) {
            if (TextSanitizer::equals((string) $existingDealNumber, $sanitizedDealNumber)) {
                return new CheckFailure(
                    'DuplicateDeal',
                    'The deal number is already imported.',
                );
            }
        }

        return null;
    }
}
