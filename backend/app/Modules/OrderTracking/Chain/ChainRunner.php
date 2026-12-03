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
            $failure = $handler->handle($payload);

            if ($failure !== null) {
                return $failure;
            }
        }

        return null;
    }
}
