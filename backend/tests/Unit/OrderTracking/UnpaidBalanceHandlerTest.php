<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\UnpaidBalance;
use PHPUnit\Framework\TestCase;

class UnpaidBalanceHandlerTest extends TestCase
{
    public function test_true_returns_a_warning_separately_from_failures(): void
    {
        $result = (new ChainRunner([new UnpaidBalance()]))->runWithWarnings([
            'unpaid_balance_result' => true,
        ]);

        $this->assertNull($result->failure);
        $this->assertCount(1, $result->warnings);
        $this->assertSame('UnpaidBalance', $result->warnings[0]->checkName);
    }

    public function test_false_returns_no_warning_or_failure(): void
    {
        $result = (new ChainRunner([new UnpaidBalance()]))->runWithWarnings([
            'unpaid_balance_result' => false,
        ]);

        $this->assertNull($result->failure);
        $this->assertSame([], $result->warnings);
    }

    public function test_missing_or_non_boolean_input_fails(): void
    {
        $invalidPayloads = [];
        $invalidPayloads[] = [];

        foreach ([null, 0, 1, 'true', 'false', []] as $invalidResult) {
            $invalidPayloads[] = ['unpaid_balance_result' => $invalidResult];
        }

        $invalidPayloads[] = ['has_unpaid_balance' => true];

        foreach ($invalidPayloads as $payload) {
            $result = (new ChainRunner([new UnpaidBalance()]))->runWithWarnings($payload);

            $this->assertInstanceOf(CheckFailure::class, $result->failure);
            $this->assertSame('UnpaidBalance', $result->failure->checkName);
            $this->assertSame([], $result->warnings);
        }
    }
}
