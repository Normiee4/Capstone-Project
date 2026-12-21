<?php

namespace App\Jobs;

use App\Modules\OrderTracking\Services\Bitrix24MirrorService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Mirrors one Bitrix24 deal's Operation Process stage onto its Order Tracking deal. */
class MirrorBitrix24Deal implements ShouldQueue
{
    use Queueable;

    /** The first try plus 3 retries. */
    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public string $bitrixDealId) {}

    public function handle(Bitrix24MirrorService $service): void
    {
        $service->mirror($this->bitrixDealId);
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Bitrix24 stage mirror failed.', ['bitrix_deal_id' => $this->bitrixDealId]);
    }
}
