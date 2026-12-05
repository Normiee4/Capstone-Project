<?php

namespace App\Modules\OrderTracking\Chain;

final readonly class CheckWarning
{
    public function __construct(
        public string $checkName,
        public string $reason,
    ) {
    }
}
