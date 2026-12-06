<?php

namespace App\Modules\OrderTracking\Chain;

use App\Models\OrderTracking\PaymentMode as PaymentModeModel;

class PaymentMode implements Handler
{
    public function handle(array $payload): ?CheckFailure
    {
        $paymentModeId = $payload['payment_mode_id'] ?? null;

        if (!is_int($paymentModeId) || $paymentModeId <= 0
            || !PaymentModeModel::query()->whereKey($paymentModeId)->exists()) {
            return new CheckFailure(
                'PaymentMode',
                'A valid payment mode must be selected.',
            );
        }

        return null;
    }
}
