<?php

namespace App\Modules\OrderTracking\Services;

use Symfony\Component\HttpKernel\Exception\HttpException;

class DisconnectedDealSource implements DealSource
{
    public function fetchByBitrixDealId(string $bitrixDealId): array
    {
        throw new HttpException(503, 'Bitrix24 is not connected.');
    }
}
