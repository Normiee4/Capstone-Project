<?php

namespace App\Modules\OrderTracking\Chain;

use App\Modules\OrderTracking\Services\TextSanitizer;

class DealStage implements Handler
{
    public function handle(array $payload): ?CheckFailure
    {
        $stageName = $payload['stage_name']
            ?? $payload['stageName']
            ?? $payload['stage']
            ?? null;

        if (!is_string($stageName) || !TextSanitizer::equals($stageName, 'Deal won')) {
            return new CheckFailure(
                'DealStage',
                'The deal has not reached Deal won.',
            );
        }

        return null;
    }
}
