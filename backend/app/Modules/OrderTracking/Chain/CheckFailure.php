<?php

namespace App\Modules\OrderTracking\Chain;

final readonly class CheckFailure
{
    public function __construct(
        public string $checkName,
        public string $reason,
    ) {
    }

    public function toArray(): array
    {
        return [
            'check_name' => $this->checkName,
            'reason' => $this->reason,
        ];
    }
}
