<?php

namespace App\Modules\OrderTracking\Chain;

class Completeness implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        return null;
    }
}
