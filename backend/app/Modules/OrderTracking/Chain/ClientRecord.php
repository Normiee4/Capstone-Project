<?php

namespace App\Modules\OrderTracking\Chain;

class ClientRecord implements Handler
{
    public function handle(array $payload): ?CheckFailure
    {
        if (array_key_exists('client_exists', $payload)) {
            $exists = (bool) $payload['client_exists'];
        } else {
            $clientReference = $payload['bitrix_client_ref']
                ?? $payload['client_reference']
                ?? $payload['clientReference']
                ?? $payload['client_id']
                ?? null;

            $exists = is_string($clientReference)
                ? trim($clientReference) !== ''
                : $clientReference !== null;
        }

        if (!$exists) {
            return new CheckFailure(
                'ClientRecord',
                'The client does not exist in Bitrix24.',
            );
        }

        return null;
    }
}
