<?php

namespace App\Events;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\User;

class DealStageCompleted
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly Deal $deal,
        public readonly DealStage $stage,
        public readonly ?User $actor,
        public readonly string $eventType,
        public readonly array $payload,
    ) {
    }
}
