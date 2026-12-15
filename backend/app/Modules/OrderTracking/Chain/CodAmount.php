<?php

namespace App\Modules\OrderTracking\Chain;

class CodAmount implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        if (($payload['is_cod'] ?? false) !== true) {
            return null;
        }

        if (!array_key_exists('cod_collected_amount', $payload)
            || $payload['cod_collected_amount'] === null
            || $payload['cod_collected_amount'] === '') {
            return new CheckFailure('CodAmount', 'The COD collected amount is required.');
        }

        return null;
    }
}
