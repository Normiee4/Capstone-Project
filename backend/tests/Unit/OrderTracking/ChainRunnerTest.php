<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\Handler;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\CheckFailure;
use PHPUnit\Framework\TestCase;

class ChainRunnerTest extends TestCase
{
    public function test_it_stops_at_the_first_failure_and_returns_check_name_and_reason(): void
    {
        $afterFailure = new class implements Handler {
            public bool $called = false;

            public function handle(array $payload): ?CheckFailure
            {
                $this->called = true;

                return null;
            }
        };

        $runner = new ChainRunner([
            new class implements Handler {
                public function handle(array $payload): ?CheckFailure
                {
                    return null;
                }
            },
            new class implements Handler {
                public function handle(array $payload): ?CheckFailure
                {
                    return new CheckFailure(
                        'DuplicateDeal',
                        'The deal number already exists.',
                    );
                }
            },
            $afterFailure,
        ]);

        $failure = $runner->run([]);

        $this->assertInstanceOf(CheckFailure::class, $failure);
        $this->assertSame('DuplicateDeal', $failure->checkName);
        $this->assertSame('The deal number already exists.', $failure->reason);
        $this->assertSame([
            'check_name' => 'DuplicateDeal',
            'reason' => 'The deal number already exists.',
        ], $failure->toArray());
        $this->assertFalse($afterFailure->called);
    }

    public function test_it_returns_null_when_all_handlers_pass(): void
    {
        $runner = new ChainRunner([
            new class implements Handler {
                public function handle(array $payload): ?CheckFailure
                {
                    return null;
                }
            },
            new class implements Handler {
                public function handle(array $payload): ?CheckFailure
                {
                    return null;
                }
            },
        ]);

        $this->assertNull($runner->run([]));
    }
}
