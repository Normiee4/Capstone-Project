<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\PaymentMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentModeHandlerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_passes_when_a_payment_mode_is_selected(): void
    {
        $paymentModeId = DB::table('payment_modes')
            ->where('name', 'cash')
            ->value('id');

        $this->assertNotNull($paymentModeId);
        $this->assertNull((new PaymentMode())->handle([
            'payment_mode_id' => (int) $paymentModeId,
        ]));
    }

    public function test_it_fails_when_the_payment_mode_is_missing_or_invalid(): void
    {
        $handler = new PaymentMode();
        $invalidPayloads = [];
        $invalidPayloads[] = [];

        foreach ([null, 0, -1, '1', 1.5, PHP_INT_MAX] as $paymentModeId) {
            $invalidPayloads[] = ['payment_mode_id' => $paymentModeId];
        }

        $invalidPayloads[] = ['payment_mode' => 'cash'];

        foreach ($invalidPayloads as $payload) {
            $failure = $handler->handle($payload);

            $this->assertInstanceOf(CheckFailure::class, $failure);
            $this->assertSame('PaymentMode', $failure->checkName);
        }
    }
}
