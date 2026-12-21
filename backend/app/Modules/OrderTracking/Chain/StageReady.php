<?php

namespace App\Modules\OrderTracking\Chain;

/**
 * A deal moves to the next stage only after the stage's work is finished,
 * which the finishing action records as the status "ready" (v6.0).
 */
class StageReady implements Handler
{
    private const REASONS = [
        'accounting' => 'Approve the deal before moving it.',
        'purchasing' => 'Generate POs for every deal item before moving the deal.',
        'inventory' => 'Receive every PO in full before moving the deal.',
        'technical' => 'Approve the technical work before moving the deal.',
        'invoice' => 'Issue the invoice before moving the deal.',
        'delivery' => 'Confirm the delivery before moving the deal.',
        'collection' => 'Record full payment and the 2307 before closing the deal.',
    ];

    public function handle(array $payload): ?CheckFailure
    {
        if (($payload['status'] ?? null) === 'ready') {
            return null;
        }

        return new CheckFailure(
            'StageReady',
            self::REASONS[$payload['stage'] ?? ''] ?? 'Finish this stage before moving the deal.',
        );
    }
}
