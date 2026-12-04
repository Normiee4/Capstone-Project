<?php

namespace App\Events;

use App\Models\OrderTracking\Deal;
use App\Models\User;

class TrackingActionCompleted
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly ?Deal $deal,
        public readonly string $stage,
        public readonly ?User $actor,
        public readonly string $eventType,
        public readonly array $payload,
    ) {
    }
}
