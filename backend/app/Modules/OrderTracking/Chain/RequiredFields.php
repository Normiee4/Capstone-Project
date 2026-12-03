<?php

namespace App\Modules\OrderTracking\Chain;

use App\Modules\OrderTracking\Services\TextSanitizer;

class RequiredFields implements Handler
{
    public function handle(array $payload): ?CheckFailure
    {
        $dealNumber = $payload['deal_number'] ?? null;

        $clientReference = $payload['bitrix_client_ref']
            ?? $payload['client_reference']
            ?? $payload['clientReference']
            ?? $payload['client_id']
            ?? null;

        $items = $payload['items'] ?? null;

        if (is_string($dealNumber)) {
            $dealNumber = TextSanitizer::sanitize($dealNumber);
        }

        if (is_string($clientReference)) {
            $clientReference = trim($clientReference);
        }

        if (!$dealNumber || !$clientReference || !is_array($items) || count($items) === 0) {
            return new CheckFailure(
                'RequiredFields',
                'Deal number, client reference, and items are required.',
            );
        }

        return null;
    }
}
