<?php

namespace App\Modules\OrderTracking\Chain;

use App\Models\OrderTracking\PaymentTerm;

class PaymentTerms implements Handler
{
    public function handle(array $payload): ?CheckFailure
    {
        $termId = $payload['payment_term_id'] ?? null;

        if ($termId === null) {
            return null;
        }

        if (! is_int($termId)
            || ! PaymentTerm::query()
                ->whereKey($termId)
                ->where('type', 'client')
                ->where('is_active', true)
                ->exists()) {
            return new CheckFailure('PaymentTerms', 'The selected client payment term is not valid.');
        }

        return null;
    }
}
