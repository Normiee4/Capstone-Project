<?php

namespace App\Modules\OrderTracking\Chain;

final readonly class ChainResult
{
    /**
     * @param  array<int, CheckWarning>  $warnings
     */
    public function __construct(
        public ?CheckFailure $failure,
        public array $warnings,
    ) {
    }
}
