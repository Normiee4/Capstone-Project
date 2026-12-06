<?php

namespace App\Modules\OrderTracking\Chain;

class ChainRunner
{
    /**
     * @param  array<int, Handler>  $handlers
     */
    public function __construct(private readonly array $handlers)
    {
    }

    public function run(array $payload): ?CheckFailure
    {
        foreach ($this->handlers as $handler) {
            $result = $handler->handle($payload);

            if ($result instanceof CheckFailure) {
                return $result;
            }
        }

        return null;
    }

    public function runWithWarnings(array $payload): ChainResult
    {
        $warnings = [];

        foreach ($this->handlers as $handler) {
            $result = $handler->handle($payload);

            if ($result instanceof CheckFailure) {
                return new ChainResult($result, $warnings);
            }

            if ($result instanceof CheckWarning) {
                $warnings[] = $result;
            }
        }

        return new ChainResult(null, $warnings);
    }
}
