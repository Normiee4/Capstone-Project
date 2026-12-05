<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\Handler;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\UnpaidBalance;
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

    public function test_run_with_warnings_continues_after_a_warning_and_returns_it_separately(): void
    {
        $afterWarning = new class implements Handler {
            public bool $called = false;

            public function handle(array $payload): ?CheckFailure
            {
                $this->called = true;

                return null;
            }
        };

        $result = (new ChainRunner([
            new UnpaidBalance(),
            $afterWarning,
        ]))->runWithWarnings([
            'unpaid_balance_result' => true,
        ]);

        $this->assertTrue($afterWarning->called);
        $this->assertNull($result->failure);
        $this->assertCount(1, $result->warnings);
        $this->assertSame('UnpaidBalance', $result->warnings[0]->checkName);
    }

    public function test_run_with_warnings_keeps_earlier_warnings_when_a_later_check_blocks(): void
    {
        $blockingHandler = new class implements Handler {
            public function handle(array $payload): ?CheckFailure
            {
                return new CheckFailure('VatType', 'blocking failure');
            }
        };

        $result = (new ChainRunner([
            new UnpaidBalance(),
            $blockingHandler,
        ]))->runWithWarnings([
            'unpaid_balance_result' => true,
        ]);

        $this->assertInstanceOf(CheckFailure::class, $result->failure);
        $this->assertSame('VatType', $result->failure->checkName);
        $this->assertCount(1, $result->warnings);
        $this->assertSame('UnpaidBalance', $result->warnings[0]->checkName);
    }

    public function test_run_with_warnings_stops_at_the_first_blocking_failure(): void
    {
        $afterFailure = new class implements Handler {
            public bool $called = false;

            public function handle(array $payload): ?CheckFailure
            {
                $this->called = true;

                return null;
            }
        };
        $firstFailure = new class implements Handler {
            public function handle(array $payload): ?CheckFailure
            {
                return new CheckFailure('PaymentMode', 'first blocking failure');
            }
        };
        $laterFailure = new class implements Handler {
            public function handle(array $payload): ?CheckFailure
            {
                return new CheckFailure('VatType', 'later blocking failure');
            }
        };

        $result = (new ChainRunner([
            $firstFailure,
            $laterFailure,
            $afterFailure,
        ]))->runWithWarnings([]);

        $this->assertInstanceOf(CheckFailure::class, $result->failure);
        $this->assertSame('PaymentMode', $result->failure->checkName);
        $this->assertFalse($afterFailure->called);
    }
}
