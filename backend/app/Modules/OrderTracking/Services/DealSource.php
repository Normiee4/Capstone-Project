<?php

namespace App\Modules\OrderTracking\Services;

interface DealSource
{
    /**
     * @return array<string, mixed>
     */
    public function fetchByBitrixDealId(string $bitrixDealId): array;
}
