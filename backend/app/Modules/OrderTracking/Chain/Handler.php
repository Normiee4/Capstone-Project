<?php

namespace App\Modules\OrderTracking\Chain;

interface Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null;
}
